<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use RuntimeException;
use Symfony\Component\Process\Process;

// Joue un scénario dans un PHPUnit enfant qui n'écrit rien sur sa sortie standard : les en-têtes n'y sont pas encore
// envoyés, header() brut y fait ce qu'il fait en production, et un exit() brut n'arrête que l'enfant. L'enfant écrit sa
// référence dans un fichier que le parent lit puis compare.
final class SeparateProcess
{
    private const string RECORD_FILE_VARIABLE = 'GOLDEN_MASTER_SEPARATE_PROCESS_RECORD';
    private const int TIMEOUT_SECONDS = 120;
    private const string TEST_FILE = 'integration_tests/GoldenMaster/GoldenMasterTest.php';
    private const string XDEBUG_MODE_VARIABLE = 'XDEBUG_MODE';
    // Le mode de la CI, celui des références ; il relève les en-têtes de header(), quel que soit le mode du parent.
    private const string CHILD_XDEBUG_MODE = 'coverage';

    public static function isTheChild(): bool
    {
        return getenv(self::RECORD_FILE_VARIABLE) !== false;
    }

    // Côté enfant.
    /**
     * @return list<string>
     */
    public static function headersSentByThePage(): array
    {
        if (!XdebugModes::ofThisProcess()->recordsRawHeaders()) {
            throw new RuntimeException(
                'Un scénario « processus: séparé » lit les en-têtes de header() par Xdebug, que le sous-processus lance en mode '
                . self::CHILD_XDEBUG_MODE . " : l'extension Xdebug doit être chargée"
            );
        }

        return array_values(xdebug_get_headers());
    }

    public static function deliver(string $record): void
    {
        $path = (string)getenv(self::RECORD_FILE_VARIABLE);
        if (file_put_contents($path, $record) === false) {
            throw new RuntimeException("Écriture de la référence du sous-processus dans $path impossible");
        }
    }

    // Côté parent.
    public static function record(Scenario $scenario, string $projectDir): string
    {
        $recordPath = tempnam(sys_get_temp_dir(), 'golden-master-record');
        if ($recordPath === false) {
            throw new RuntimeException('Création du fichier de référence du sous-processus impossible');
        }
        try {
            $process = new Process(
                [PHP_BINARY, ...self::localSessionStore(), 'vendor/bin/phpunit', '--stderr', '--do-not-cache-result', '--no-coverage', '--filter', self::filter($scenario), self::TEST_FILE],
                $projectDir,
                [self::RECORD_FILE_VARIABLE => $recordPath, self::XDEBUG_MODE_VARIABLE => self::CHILD_XDEBUG_MODE],
                null,
                self::TIMEOUT_SECONDS
            );
            $process->run();
            $record = file_get_contents($recordPath);
            if ($record === false || $record === '') {
                throw new RuntimeException(
                    "Le sous-processus de {$scenario->name()} n'a rien enregistré (code {$process->getExitCode()}) :\n"
                    . $process->getOutput() . $process->getErrorOutput()
                );
            }

            return $record;
        } finally {
            unlink($recordPath);
        }
    }

    // L'image range les sessions natives dans Redis, absent du job de CI : session_start() y échoue. L'enfant range les
    // siennes dans des fichiers, et la page voit un stockage de session qui répond, qu'il y ait un Redis ou non.
    private static function localSessionStore(): array
    {
        return ['-d', 'session.save_handler=files', '-d', 'session.save_path=' . sys_get_temp_dir()];
    }

    private static function filter(Scenario $scenario): string
    {
        return '/' . preg_quote('::testThePageBehavesAsRecorded with data set "' . $scenario->name() . '"', '/') . '$/';
    }
}
