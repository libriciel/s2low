<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Lib;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use S2lowLegacy\Lib\OpenStackContainerStore;
use S2lowLegacy\Lib\OpenStackContainerWrapper;
use S2lowLegacy\Lib\OpenStackSwiftWrapper;
use S2lowLegacy\Lib\PausingQueueException;
use S2lowLegacy\Lib\UnrecoverableException;

final class OpenStackSwiftWrapperFileExistsOnCloudTest extends TestCase
{
    private const CONTAINER_NAME = 'helios_pes_retour';
    private const FILENAME = 'PES2R_RCE_P_250_00_078026_20261125.xml';

    public function testLetsThePauseRequestedByOpenStackThrough(): void
    {
        $containerWrapper = $this->createStub(OpenStackContainerWrapper::class);
        $containerWrapper->method('objectExists')
            ->willThrowException(new PausingQueueException('[Openstack] Nombre de tentatives dépassé'));
        $containersStore = $this->createStub(OpenStackContainerStore::class);
        $containersStore->method('getContainerWrapper')->willReturn($containerWrapper);

        $this->expectException(PausingQueueException::class);

        (new OpenStackSwiftWrapper($containersStore, new NullLogger(), true))
            ->fileExistsOnCloud(self::CONTAINER_NAME, self::FILENAME);
    }

    public function testAnswersFalseWhenTheContainerIsNotConfigured(): void
    {
        $containersStore = $this->createStub(OpenStackContainerStore::class);
        $containersStore->method('getContainerWrapper')
            ->willThrowException(new UnrecoverableException('Impossible de trouver la configuration Openstack'));

        $fileExists = (new OpenStackSwiftWrapper($containersStore, new NullLogger(), true))
            ->fileExistsOnCloud(self::CONTAINER_NAME, self::FILENAME);

        self::assertFalse($fileExists);
    }
}
