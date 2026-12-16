<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use PHPUnit\Framework\TestCase;

final class XdebugModesTest extends TestCase
{
    public function testRecordsRawHeadersInCoverageMode(): void
    {
        static::assertTrue((new XdebugModes(['coverage']))->recordsRawHeaders());
    }

    public function testRecordsRawHeadersInDevelopMode(): void
    {
        static::assertTrue((new XdebugModes(['develop', 'debug']))->recordsRawHeaders());
    }

    public function testRecordsNoRawHeadersWhenXdebugIsOff(): void
    {
        static::assertFalse((new XdebugModes([]))->recordsRawHeaders());
    }

    public function testDevelopModeDelaysTheDestructionOfTheVariablesOfAThrowingFunction(): void
    {
        static::assertTrue((new XdebugModes(['develop']))->delaysDestructionAfterAnException());
    }

    public function testCoverageModeDestroysTheVariablesOfAThrowingFunctionAtOnce(): void
    {
        static::assertFalse((new XdebugModes(['coverage']))->delaysDestructionAfterAnException());
    }

    public function testNoModeDestroysTheVariablesOfAThrowingFunctionAtOnce(): void
    {
        static::assertFalse((new XdebugModes([]))->delaysDestructionAfterAnException());
    }
}
