<?php

namespace IntegrationTests\EndpointApiHelios;

use S2low\Enum\HeliosStatus;
use S2low\Enum\UserRole;
use HeliosUtilitiesTestTrait;
use IntegrationTests\S2lowIntegrationTestCase;
use S2low\Repository\HeliosTransactionRepository;
use S2low\Services\Helios\HeliosStatusChange;
use S2lowLegacy\Model\HeliosTransactionsSQL;

class GetStatusTest extends S2lowIntegrationTestCase
{
    use HeliosUtilitiesTestTrait;

    private HeliosTransactionsSQL $heliosTransactionsSQL;

    public function setUp(): void
    {
        parent::setUp();
        $this->heliosTransactionsSQL = new HeliosTransactionsSQL(
            $this->getSQLQuery(),
            new HeliosStatusChange($this->getSQLQuery()->getConnection()),
            new HeliosTransactionRepository($this->getSQLQuery()->getConnection())
        );
    }

    public function getHeliosTransactionsSQL(): HeliosTransactionsSQL
    {
        return $this->heliosTransactionsSQL;
    }

    protected function dataProvider(): array
    {
        return [
            [
                [
                    'status' => HeliosStatus::ACQUITTE->value,
                    'statusEnReponse' => HeliosStatus::TRANSMIS->value
                ]
            ],
            [
                [
                    'status' => HeliosStatus::REFUSE->value,
                    'statusEnReponse' => HeliosStatus::TRANSMIS->value
                ]
            ],
            [
                [
                    'status' => HeliosStatus::INFORMATION_DISPONIBLE->value,
                    'statusEnReponse' => HeliosStatus::TRANSMIS->value
                ]
            ],
            [
                [
                    'status' => HeliosStatus::POSTE->value,
                    'statusEnReponse' => HeliosStatus::POSTE->value
                ]
            ],
            [
                [
                    'status' => HeliosStatus::EN_ATTENTE->value,
                    'statusEnReponse' => HeliosStatus::EN_ATTENTE->value
                ]
            ],
            [
                [
                    'status' => HeliosStatus::DETRUITE->value,
                    'statusEnReponse' => HeliosStatus::DETRUITE->value
                ]
            ],
            [
                [
                    'status' => HeliosStatus::EN_TRAITEMENT->value,
                    'statusEnReponse' => HeliosStatus::EN_TRAITEMENT->value
                ]
            ],
            [
                [
                    'status' => HeliosStatus::A_DETRUIRE->value,
                    'statusEnReponse' => HeliosStatus::A_DETRUIRE->value
                ]
            ],
            [
                [
                    'status' => HeliosStatus::ERREUR_SAE_DOCUMENTS_INDISPONIBLES->value,
                    'statusEnReponse' => HeliosStatus::ERREUR_SAE_DOCUMENTS_INDISPONIBLES->value
                ]
            ],
        ];
    }

    /**
     * @dataProvider dataProvider
     */
    public function testShouldReturnGoodStatus($data): void
    {
        $transactionId = $this->createTransaction(
            1,
            $data['status'],
        );

        $_GET['transaction'] = $transactionId;

        $client = $this->client;
        $this->setUserWithRole(UserRole::Utilisateur);

        $client->request(
            'GET',
            '/modules/helios/api/helios_transac_get_status.php',
            [
                'transaction' => $transactionId,
            ],
        );

        $response = $client->getResponse();

        static::assertStringContainsString('<resultat>OK</resultat>', $response->getContent());
        static::assertStringContainsString(
            '<status>' . $data['statusEnReponse'] . '</status>',
            $response->getContent()
        );
    }
}
