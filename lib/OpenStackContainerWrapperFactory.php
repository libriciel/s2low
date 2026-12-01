<?php

namespace S2lowLegacy\Lib;

use OpenStack\OpenStack;
use Psr\Log\LoggerInterface;

class OpenStackContainerWrapperFactory
{
    private const CONNECT_TIMEOUT_SECONDS = 10;
    private const STALLED_TRANSFER_TIMEOUT_SECONDS = 60;

    private LoggerInterface $logger;

    public function __construct(
        LoggerInterface $logger,
        private readonly int $stalledTransferTimeoutSeconds = self::STALLED_TRANSFER_TIMEOUT_SECONDS
    ) {
        $this->logger = $logger;
    }

    public function getContainerWrapper(string $containerName, OpenStackConfig $configuration)
    {

        $containerFullName = $configuration->openstack_swift_container_prefix . $containerName;

        $parametres = [
            "authUrl" => $configuration->openstack_authentication_url_v3,
            "region" => $configuration->openstack_region,
            "user" => [
                'name' => $configuration->openstack_username,
                'password' => $configuration->openstack_password,
                'domain' => ['name' => 'Default']
            ],
            'requestOptions' => [
                'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
                // Pas d'option « timeout » : elle borne la durée totale et couperait l'envoi des gros fichiers.
                'curl' => [
                    CURLOPT_LOW_SPEED_LIMIT => 1,
                    CURLOPT_LOW_SPEED_TIME => $this->stalledTransferTimeoutSeconds,
                ],
            ],
        ];

        $openStack = new OpenStack($parametres);

        $openStackContainerFetcher = new OpenStackContainerFetcher($containerFullName, $parametres, $openStack, $this->logger);

        return new OpenStackContainerWrapper(
            $openStackContainerFetcher,
            $this->logger,
            new OpenStackStateManager(
                $this->logger
            )
        );
    }
}
