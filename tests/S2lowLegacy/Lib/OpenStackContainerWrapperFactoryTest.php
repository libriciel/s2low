<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Lib;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use S2lowLegacy\Lib\OpenStackConfig;
use S2lowLegacy\Lib\OpenStackContainerWrapperFactory;

final class OpenStackContainerWrapperFactoryTest extends TestCase
{
    private const STALLED_TRANSFER_TIMEOUT_SECONDS = 1;
    private const SILENT_SERVER_LIFETIME_SECONDS = 20;
    private const MAX_EXPECTED_DURATION_SECONDS = 10;

    /** @var resource|null */
    private $silentServer = null;

    protected function tearDown(): void
    {
        if (is_resource($this->silentServer)) {
            proc_terminate($this->silentServer);
            proc_close($this->silentServer);
        }
    }

    public function testGivesUpOnAServerThatNeverAnswers(): void
    {
        $factory = new OpenStackContainerWrapperFactory(new NullLogger(), self::STALLED_TRANSFER_TIMEOUT_SECONDS);
        $containerWrapper = $factory->getContainerWrapper(
            'helios_pes_retour',
            $this->createConfigPointingTo($this->startSilentServer())
        );

        $start = hrtime(true);
        $objectExists = $containerWrapper->objectExists('PES2R_RCE_P_250_00_078026_20261125.xml');
        $durationSeconds = (hrtime(true) - $start) / 1e9;

        self::assertFalse($objectExists);
        self::assertLessThan(self::MAX_EXPECTED_DURATION_SECONDS, $durationSeconds);
    }

    private function startSilentServer(): string
    {
        $script = sprintf(
            '$server = stream_socket_server("tcp://127.0.0.1:0");'
            . ' fwrite(STDOUT, stream_socket_get_name($server, false) . "\n");'
            . ' sleep(%d);',
            self::SILENT_SERVER_LIFETIME_SECONDS
        );
        $this->silentServer = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w']], $pipes);
        if (!is_resource($this->silentServer)) {
            throw new RuntimeException('Impossible de démarrer le serveur TCP muet');
        }

        $address = fgets($pipes[1]);
        if ($address === false) {
            throw new RuntimeException("Le serveur TCP muet n'a pas donné son adresse");
        }

        return trim($address);
    }

    private function createConfigPointingTo(string $address): OpenStackConfig
    {
        return new OpenStackConfig(
            openstack_authentication_url_v3: "http://$address/v3",
            openstack_username: 'utilisateur',
            openstack_password: 'mot-de-passe',
            openstack_tenant: 'tenant',
            openstack_region: 'region',
            openstack_swift_container_prefix: 'test_'
        );
    }
}
