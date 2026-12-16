<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SeparateProcessTest extends TestCase
{
    private const string SCENARIO_WITH_RAW_HEADER = 'modules/actes/admin/delete-response.php#refus-administrateur-de-collectivite';

    private string|false $xdebugModeOfTheRun;

    protected function setUp(): void
    {
        $this->xdebugModeOfTheRun = $_ENV['XDEBUG_MODE'] ?? false;
    }

    protected function tearDown(): void
    {
        if ($this->xdebugModeOfTheRun === false) {
            unset($_ENV['XDEBUG_MODE']);
        } else {
            $_ENV['XDEBUG_MODE'] = $this->xdebugModeOfTheRun;
        }
    }

    public function testRecordsTheRawHeadersOfThePageWhenPhpunitRunsWithXdebugOff(): void
    {
        $scenario = $this->scenario(self::SCENARIO_WITH_RAW_HEADER);
        $_ENV['XDEBUG_MODE'] = 'off';

        $record = SeparateProcess::record($scenario, dirname(__DIR__, 2));

        static::assertSame(
            file_get_contents(ScenarioCatalog::REFERENCES_DIR . '/' . $scenario->referencePath()),
            $record
        );
    }

    private function scenario(string $name): Scenario
    {
        foreach ((new ScenarioCatalog())->scenarios() as $scenario) {
            if ($scenario->name() === $name) {
                return $scenario;
            }
        }
        throw new RuntimeException("Scénario $name introuvable");
    }
}
