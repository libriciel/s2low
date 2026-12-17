<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use Dom\HTMLDocument;
use Exception;
use IntegrationTests\GoldenMaster\Doubles\ExternalCalls;
use IntegrationTests\S2lowIntegrationTestCase;
use Libriciel\LibActes\ArchiveValidator;
use PHPUnit\Util\ErrorHandler;
use S2lowLegacy\Lib\FrontController;
use S2lowLegacy\Lib\ObjectInstancier;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class GoldenMasterTest extends S2lowIntegrationTestCase
{
    private const string UPDATE_VARIABLE = 'GOLDEN_MASTER_UPDATE';
    private const array SIGNIFICANT_HEADERS = ['Location', 'Content-Type', 'Content-Disposition'];
    private const int FIRST_GENERATED_ID = 100;
    private const int RANDOM_SEED = 1642;
    private const string PAGE_SAVEPOINT = 'golden_master_page';
    private const string ABORTED_TRANSACTION_STATE = '25P02';
    private const string DATED_ARCHIVE_SIZE = '"file_size":%d';
    private const string DATED_ARCHIVE_SIZE_MARKER = '"file_size":"{TAILLE_ARCHIVE_DATEE}"';
    private const array TABLES_READ_WITHOUT_ORDER_BY = ['helios_status'];
    // Le test lit déjà users dans sa transaction : un processus séparé attendrait son verrou jusqu'au délai.
    private const array TABLES_ALSO_READ_BY_THE_TEST = ['users'];
    private const string UNOBSERVABLE_TABLE = '(état non observable : une requête de la page a échoué et annulé la transaction du test)';
    private const string RESET_SEQUENCES = <<<'SQL'
        DO $$
        DECLARE
            sequence RECORD;
        BEGIN
            FOR sequence IN (SELECT sequence_name FROM information_schema.sequences WHERE sequence_schema = 'public') LOOP
                EXECUTE 'ALTER SEQUENCE public.' || quote_ident(sequence.sequence_name) || ' RESTART WITH %d';
            END LOOP;
        END $$;
        SQL;

    private int $outputBufferLevel;
    private ?StorageObserver $storage = null;
    private ?TemporaryFolders $temporaryFolders = null;
    private bool $isRecorded = false;
    private ?ExternalCalls $externalCalls = null;
    private UploadedFiles $uploadedFiles;
    private string $workingDirectory;

    // Un diagnostic émis à la destruction d'un objet (curl_close dans CurlWrapper::__destruct) sortirait de la page qui
    // l'émet en production : le relevé ne serait plus celui de la page.
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (XdebugModes::ofThisProcess()->delaysDestructionAfterAnException()) {
            throw new RuntimeException(
                'Xdebug en mode develop garde les variables des fonctions traversées par les dernières exceptions, et retarde '
                . 'leur destruction : lancer le golden master avec XDEBUG_MODE=coverage (CI) ou XDEBUG_MODE=off (voir README.md)'
            );
        }
        self::loadWithoutItsCompilationDiagnostics(ArchiveValidator::class);
    }

    // PHP émet la dépréciation « Using ${var} in strings » en compilant ArchiveValidator : une seule fois par processus, à la
    // première page qui le charge. Selon l'ordre des scénarios, ou des suites qui l'ont déjà chargé, elle sortirait d'une page
    // ou d'une autre.
    private static function loadWithoutItsCompilationDiagnostics(string $class): void
    {
        $reporting = error_reporting(E_ALL & ~E_DEPRECATED);
        try {
            class_exists($class);
        } finally {
            error_reporting($reporting);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->outputBufferLevel = ob_get_level();
        $this->uploadedFiles = new UploadedFiles($this->projectDir);
        $this->workingDirectory = (string)getcwd();
    }

    protected function tearDown(): void
    {
        // Une page qui échoue en plein rendu laisse ouverts les tampons de sortie qu'elle avait démarrés.
        while (ob_get_level() > $this->outputBufferLevel) {
            ob_end_clean();
        }
        $_FILES = [];
        $this->uploadedFiles->remove();
        $this->returnToTheWorkingDirectory();
        ClientCertificate::withdraw();
        $this->storage?->restore();
        $this->temporaryFolders?->removeCreatedSince();
        parent::tearDown();
    }

    public static function scenarios(): iterable
    {
        foreach ((new ScenarioCatalog())->scenarios() as $scenario) {
            yield $scenario->name() => [$scenario];
        }
    }

    /**
     * @dataProvider scenarios
     */
    public function testThePageBehavesAsRecorded(Scenario $scenario): void
    {
        if (SeparateProcess::isTheChild()) {
            SeparateProcess::deliver($this->playAndRecord($scenario));
            $this->addToAssertionCount(1);

            return;
        }
        $actual = $scenario->runsInSeparateProcess
            ? SeparateProcess::record($scenario, $this->projectDir)
            : $this->playAndRecord($scenario);

        $referencePath = ScenarioCatalog::REFERENCES_DIR . '/' . $scenario->referencePath();
        if (getenv(self::UPDATE_VARIABLE) === '1') {
            $this->writeReference($referencePath, $actual);
            static::markTestIncomplete("Référence réécrite : $referencePath");
        }
        static::assertFileExists(
            $referencePath,
            "Pas de référence pour {$scenario->name()} : la créer avec " . self::UPDATE_VARIABLE . '=1 (voir README.md)'
        );
        static::assertSame(file_get_contents($referencePath), $actual, "La page s'écarte de sa référence : {$scenario->name()}");
    }

    private function playAndRecord(Scenario $scenario): string
    {
        $this->startFromTheBaseState($scenario);
        $frontController = $this->recordRedirects();
        if (SeparateProcess::isTheChild()) {
            register_shutdown_function($this->recordAfterExit(...), $scenario, $frontController);
        }

        $this->play($scenario);
        $record = $this->recordOf($scenario, $frontController, PageResponse::fromSymfony($this->client->getResponse(), self::SIGNIFICANT_HEADERS));
        $this->isRecorded = true;

        return $record;
    }

    // Un exit() brut de la page arrête le sous-processus : sa sortie est encore dans les tampons ouverts depuis le début
    // du test, que PHP enverrait au navigateur après les fonctions d'arrêt.
    private function recordAfterExit(Scenario $scenario, RedirectRecordingFrontController $frontController): void
    {
        if ($this->isRecorded) {
            return;
        }
        $output = '';
        while (ob_get_level() > $this->outputBufferLevel) {
            $output = ob_get_clean() . $output;
        }
        SeparateProcess::deliver($this->recordOf($scenario, $frontController, PageResponse::afterExit($output)));
        $this->storage?->restore();
        $this->temporaryFolders?->removeCreatedSince();
        $this->uploadedFiles->remove();
    }

    private function startFromTheBaseState(Scenario $scenario): void
    {
        $this->temporaryFolders = TemporaryFolders::observe();
        $this->sqlQuery->query(sprintf(self::RESET_SEQUENCES, self::FIRST_GENERATED_ID));
        (new FreshTableLayout($this->sqlQuery, $this->tablesToRestore()))->restore();
        mt_srand(self::RANDOM_SEED);
        if ($scenario->role === null) {
            $this->client = $this->createClientWithCertificat('', false);
        } else {
            $this->setUserWithRole($scenario->role);
        }
        foreach ($scenario->given as $statement) {
            $this->sqlQuery->query($statement);
        }
        $this->externalCalls = $scenario->externalServices?->install(self::getContainer());
        $scenario->clientCertificate?->present(self::getContainer(), $this->projectDir);
        if ($scenario->storedFiles !== null) {
            $this->storage = new StorageObserver(WORKSPACE_DIRECTORY, [
                'WORKSPACE_DIRECTORY' => WORKSPACE_DIRECTORY,
                'app.actes.files_upload_root' => (string)self::getContainer()->getParameter('app.actes.files_upload_root'),
            ]);
            $this->storage->placeFiles($scenario->storedFiles, $this->projectDir);
        }
    }

    /**
     * @return list<string>
     */
    private function tablesToRestore(): array
    {
        if (SeparateProcess::isTheChild()) {
            return self::TABLES_READ_WITHOUT_ORDER_BY;
        }

        return [...self::TABLES_READ_WITHOUT_ORDER_BY, ...self::TABLES_ALSO_READ_BY_THE_TEST];
    }

    /**
     * @return array<string, list<string>>
     */
    private function observations(): array
    {
        $observations = [];
        if ($this->externalCalls !== null) {
            $observations['appels externes'] = $this->externalCalls->all();
        }
        if ($this->storage !== null) {
            $observations['stockage'] = $this->storage->changes();
        }

        return $observations;
    }

    private function recordRedirects(): RedirectRecordingFrontController
    {
        $frontController = new RedirectRecordingFrontController(new ObjectInstancier(self::getContainer()));
        self::getContainer()->set(FrontController::class, $frontController);

        return $frontController;
    }

    private function play(Scenario $scenario): void
    {
        $_GET = $scenario->query;
        $_POST = $scenario->form;
        $_FILES = $this->uploadedFiles->post($scenario->files);
        $this->sqlQuery->query('SAVEPOINT ' . self::PAGE_SAVEPOINT);

        $this->withTheErrorHandlersOfAGoldenMasterRunAlone(
            fn() => $this->client->request($scenario->method, $scenario->requestUri(), $scenario->form)
        );
    }

    // PHPUnit n'installe son gestionnaire d'erreurs que si aucun n'est en place. Quand un test précédent a démarré le
    // noyau hors d'un test (fournisseur de données), les gestionnaires de Symfony restent en place pour toute la suite :
    // les dépréciations disparaissent et les messages d'erreur changent. La page est donc jouée sous les gestionnaires
    // qu'elle a quand le golden master tourne seul.
    private function withTheErrorHandlersOfAGoldenMasterRunAlone(callable $request): void
    {
        set_error_handler(new ErrorHandler(
            convertDeprecationsToExceptions: false,
            convertErrorsToExceptions: true,
            convertNoticesToExceptions: true,
            convertWarningsToExceptions: true,
        ));
        set_exception_handler(null);
        try {
            $request();
        } finally {
            restore_exception_handler();
            restore_error_handler();
        }
    }

    // L'enveloppe Actes construit son archive après chdir() dans son dossier de travail : les tests suivants du même
    // processus résolvent leurs chemins relatifs depuis la racine du projet.
    private function returnToTheWorkingDirectory(): void
    {
        if (getcwd() !== $this->workingDirectory && !chdir($this->workingDirectory)) {
            throw new RuntimeException("Retour au dossier $this->workingDirectory impossible");
        }
    }

    private function recordOf(Scenario $scenario, RedirectRecordingFrontController $frontController, PageResponse $response): string
    {
        $observations = $this->observations();
        $output = TestModeOutput::parse($response->content);
        $headers = $this->significantHeaders($response, $output, $frontController);
        $statusCode = $this->statusCode($response, $headers);
        if ($this->storage !== null && isset($headers['Content-Disposition'])) {
            $observations = ['fichier envoyé' => [BodyNormalizer::sentFile($headers['Content-Type'] ?? '', $output->body)], ...$observations];
        }

        $record = new PageRecord(
            $statusCode,
            $headers,
            $this->session(),
            $output->interceptedErrors,
            $output->diagnostics,
            $this->body($statusCode, $headers, $output),
            $this->withoutDatedArchiveSizes($this->tables($scenario)),
            $observations,
        );

        return EnvironmentMarkers::apply($record->toText());
    }

    /**
     * @return array<string, string>
     */
    private function significantHeaders(PageResponse $response, TestModeOutput $output, RedirectRecordingFrontController $frontController): array
    {
        $headers = $response->headers;
        foreach ([...$output->emittedHeaders, ...$this->rawHeaders()] as [$name, $value]) {
            foreach (self::SIGNIFICANT_HEADERS as $significantName) {
                if (strcasecmp($name, $significantName) === 0) {
                    $headers[$significantName] = $value;
                }
            }
        }
        $location = $frontController->location();
        if ($location !== null) {
            $headers['Location'] = $location;
        }

        return array_filter(array_merge(array_fill_keys(self::SIGNIFICANT_HEADERS, null), $headers), is_string(...));
    }

    /**
     * @return list<array{string, string}>
     */
    private function rawHeaders(): array
    {
        if (!SeparateProcess::isTheChild()) {
            return [];
        }

        return array_map(
            static fn(string $header): array => array_map(trim(...), explode(':', $header, 2) + [1 => '']),
            SeparateProcess::headersSentByThePage()
        );
    }

    // Hors test, envoyer « Location » sans statut de redirection fait répondre 302 par PHP.
    private function statusCode(PageResponse $response, array $headers): int
    {
        if (isset($headers['Location']) && !$response->isRedirection()) {
            return Response::HTTP_FOUND;
        }

        return $response->statusCode;
    }

    private function body(int $statusCode, array $headers, TestModeOutput $output): string
    {
        // Le navigateur n'affiche pas le corps d'une redirection.
        if ($statusCode >= 300 && $statusCode < 400) {
            return '(redirection, corps non comparé)';
        }
        // La page d'erreur de Symfony porte trace et versions : seul son titre (message et statut) est stable.
        if ($statusCode >= 500) {
            return 'page d\'erreur : ' . HTMLDocument::createFromString($output->body, LIBXML_NOERROR)->title;
        }

        return (new BodyNormalizer())->normalize($headers['Content-Type'] ?? '', $output->body);
    }

    /**
     * @return list<string>
     */
    private function session(): array
    {
        $lines = [];
        foreach ($_SESSION as $key => $value) {
            $lines[] = "$key: " . json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        return $lines;
    }

    /**
     * @return array<string, list<string>>
     */
    private function tables(Scenario $scenario): array
    {
        if ($this->theTransactionIsAborted()) {
            $this->sqlQuery->query('ROLLBACK TO SAVEPOINT ' . self::PAGE_SAVEPOINT);

            return array_fill_keys($scenario->tables, [self::UNOBSERVABLE_TABLE]);
        }
        $tables = [];
        foreach ($scenario->tables as $table) {
            $rows = array_map(
                static fn(array $row): string => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                $this->sqlQuery->query("SELECT * FROM $table")
            );
            sort($rows, SORT_NATURAL);
            $tables[$table] = $rows;
        }

        return $tables;
    }

    // La taille compressée d'une archive tar.gz que la page vient d'écrire dépend de l'heure inscrite dans ses entrées.
    /**
     * @param array<string, list<string>> $tables
     * @return array<string, list<string>>
     */
    private function withoutDatedArchiveSizes(array $tables): array
    {
        $markers = [];
        foreach ($this->storage?->sizesOfWrittenDatedArchives() ?? [] as $sizeBytes) {
            $markers[sprintf(self::DATED_ARCHIVE_SIZE, $sizeBytes) . ','] = self::DATED_ARCHIVE_SIZE_MARKER . ',';
            $markers[sprintf(self::DATED_ARCHIVE_SIZE, $sizeBytes) . '}'] = self::DATED_ARCHIVE_SIZE_MARKER . '}';
        }

        return array_map(static fn(array $rows): array => array_map(static fn(string $row): string => strtr($row, $markers), $rows), $tables);
    }

    // Hors test, chaque requête est validée seule ; ici, une requête en échec annule la transaction qui isole le test.
    private function theTransactionIsAborted(): bool
    {
        try {
            $this->sqlQuery->query('SELECT 1');
        } catch (Exception $exception) {
            if (str_contains($exception->getMessage(), self::ABORTED_TRANSACTION_STATE)) {
                return true;
            }
            throw $exception;
        }

        return false;
    }

    private function writeReference(string $path, string $record): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException("Création du dossier $directory impossible");
        }
        if (file_put_contents($path, $record) === false) {
            throw new RuntimeException("Écriture de $path impossible");
        }
    }
}
