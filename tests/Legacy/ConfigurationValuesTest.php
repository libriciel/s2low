<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class ConfigurationValuesTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string EXPECTED_VALUES = __DIR__ . '/fixtures/configuration-values/expected-values.json';
    private const string DUMP_SCRIPT = 'tests/Legacy/fixtures/configuration-values/dump-configuration.php';
    private const string SETTINGS_GENERATOR = 'docker/app/generate-config.sh';
    private const string CONSTANTS_ALLOWLIST = __DIR__ . '/allowlists/configuration-constants.txt';
    private const string PROJECT_DIR_PLACEHOLDER = '%project_dir%';
    private const int TIMEOUT_SECONDS = 120;

    /**
     * @dataProvider scenarios
     */
    public function testEveryConstantKeepsItsEffectiveValue(string $scenario): void
    {
        $expected = $this->expectedValues()[$scenario];
        $stillDefinedConstants = array_intersect_key($expected['constants'], array_flip($this->allowlistedConstants()));

        $actual = $this->dumpConfiguration($expected['environment'], array_keys($stillDefinedConstants), []);

        static::assertSame($stillDefinedConstants, $actual['constants']);
    }

    /**
     * @dataProvider scenarios
     */
    public function testEveryParameterKeepsItsEffectiveValue(string $scenario): void
    {
        $expected = $this->expectedValues()[$scenario];

        $actual = $this->dumpConfiguration($expected['environment'], [], array_keys($expected['parameters']));

        static::assertSame($expected['parameters'], $actual['parameters']);
    }

    public function scenarios(): array
    {
        return [
            'variables renseignées' => ['variables renseignées'],
            'variables absentes' => ['variables absentes'],
        ];
    }

    private function dumpConfiguration(array $environment, array $constantNames, array $parameterNames): array
    {
        $settingsFile = tempnam(sys_get_temp_dir(), 'settings-');
        static::assertIsString($settingsFile, 'Fichier temporaire impossible à créer');
        try {
            $generator = $this->isolatedProcess($environment, ['bash', self::SETTINGS_GENERATOR]);
            $generator->mustRun();
            static::assertNotFalse(file_put_contents($settingsFile, $generator->getOutput()));

            $dump = $this->isolatedProcess($environment, [
                PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'xdebug.mode=off', self::DUMP_SCRIPT,
                $settingsFile,
                json_encode($constantNames, JSON_THROW_ON_ERROR),
                json_encode($parameterNames, JSON_THROW_ON_ERROR),
            ]);
            $dump->mustRun();
        } finally {
            unlink($settingsFile);
        }
        $projectDir = realpath(self::PROJECT_DIR);
        static::assertIsString($projectDir);
        $output = str_replace($projectDir, self::PROJECT_DIR_PLACEHOLDER, $dump->getOutput());

        return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    }

    private function isolatedProcess(array $environment, array $command): Process
    {
        $variables = ['PATH=' . getenv('PATH')];
        foreach ($environment as $name => $value) {
            $variables[] = $name . '=' . $value;
        }
        $process = new Process(['env', '-i', ...$variables, ...$command], self::PROJECT_DIR);
        $process->setTimeout(self::TIMEOUT_SECONDS);

        return $process;
    }

    private function expectedValues(): array
    {
        $contents = file_get_contents(self::EXPECTED_VALUES);
        static::assertIsString($contents, 'Valeurs attendues illisibles : ' . self::EXPECTED_VALUES);

        return json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    }

    private function allowlistedConstants(): array
    {
        $constants = file(self::CONSTANTS_ALLOWLIST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertIsArray($constants, 'Liste illisible : ' . self::CONSTANTS_ALLOWLIST);

        return $constants;
    }
}
