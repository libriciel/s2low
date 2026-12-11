<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use Dom\HTMLDocument;
use Exception;
use IntegrationTests\S2lowIntegrationTestCase;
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->outputBufferLevel = ob_get_level();
    }

    protected function tearDown(): void
    {
        // Une page qui échoue en plein rendu laisse ouverts les tampons de sortie qu'elle avait démarrés.
        while (ob_get_level() > $this->outputBufferLevel) {
            ob_end_clean();
        }
        $_FILES = [];
        $this->storage?->restore();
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
        $this->startFromTheBaseState($scenario);
        $frontController = $this->recordRedirects();

        $this->play($scenario);
        $observations = $this->observations();

        $actual = $this->recordOf($scenario, $frontController, $observations);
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

    private function startFromTheBaseState(Scenario $scenario): void
    {
        $this->sqlQuery->query(sprintf(self::RESET_SEQUENCES, self::FIRST_GENERATED_ID));
        mt_srand(self::RANDOM_SEED);
        if ($scenario->role === null) {
            $this->client = $this->createClientWithCertificat('', false);
        } else {
            $this->setUserWithRole($scenario->role);
        }
        foreach ($scenario->given as $statement) {
            $this->sqlQuery->query($statement);
        }
        if ($scenario->storedFiles !== null) {
            $this->storage = new StorageObserver(WORKSPACE_DIRECTORY, [
                'WORKSPACE_DIRECTORY' => WORKSPACE_DIRECTORY,
                'app.actes.files_upload_root' => (string)self::getContainer()->getParameter('app.actes.files_upload_root'),
            ]);
            $this->storage->placeFiles($scenario->storedFiles, $this->projectDir);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function observations(): array
    {
        if ($this->storage === null) {
            return [];
        }

        return ['stockage' => $this->storage->changes()];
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
        $_FILES = array_map($this->uploadedFile(...), $scenario->files);
        $this->sqlQuery->query('SAVEPOINT ' . self::PAGE_SAVEPOINT);

        $this->client->request($scenario->method, $scenario->requestUri(), $scenario->form);
    }

    private function uploadedFile(string $fixture): array
    {
        $path = "$this->projectDir/$fixture";

        return ['name' => basename($path), 'type' => 'application/octet-stream', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
    }

    /**
     * @param array<string, list<string>> $observations
     */
    private function recordOf(Scenario $scenario, RedirectRecordingFrontController $frontController, array $observations): string
    {
        $response = $this->client->getResponse();
        $output = TestModeOutput::parse((string)$response->getContent());
        $headers = $this->significantHeaders($response, $output, $frontController);
        $statusCode = $this->statusCode($response, $headers);
        if ($this->storage !== null && isset($headers['Content-Disposition'])) {
            $observations = ['fichier envoyé' => [BodyNormalizer::fingerprint($output->body)], ...$observations];
        }

        $record = new PageRecord(
            $statusCode,
            $headers,
            $this->session(),
            $output->interceptedErrors,
            $output->diagnostics,
            $this->body($statusCode, $headers, $output),
            $this->tables($scenario),
            $observations,
        );

        return EnvironmentMarkers::apply($record->toText());
    }

    /**
     * @return array<string, string>
     */
    private function significantHeaders(Response $response, TestModeOutput $output, RedirectRecordingFrontController $frontController): array
    {
        $headers = [];
        foreach (self::SIGNIFICANT_HEADERS as $name) {
            if ($response->headers->has($name)) {
                $headers[$name] = (string)$response->headers->get($name);
            }
        }
        foreach ($output->emittedHeaders as [$name, $value]) {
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

    // Hors test, envoyer « Location » sans statut de redirection fait répondre 302 par PHP.
    private function statusCode(Response $response, array $headers): int
    {
        if (isset($headers['Location']) && !$response->isRedirection()) {
            return Response::HTTP_FOUND;
        }

        return $response->getStatusCode();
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
