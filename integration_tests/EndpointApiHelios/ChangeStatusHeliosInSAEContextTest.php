<?php

namespace EndpointApiHelios;

use HeliosUtilitiesTestTrait;
use IntegrationTests\S2lowIntegrationTestCase;
use S2low\Enum\HeliosStatus;
use S2low\Enum\UserRole;
use S2lowLegacy\Class\Database;
use S2low\Repository\HeliosTransactionRepository;
use S2low\Services\Helios\HeliosStatusChange;
use S2lowLegacy\Model\HeliosTransactionsSQL;

class ChangeStatusHeliosInSAEContextTest extends S2lowIntegrationTestCase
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
                    'user_role' => UserRole::Archiviste,
                    'status_transaction_cree' => HeliosStatus::INFORMATION_DISPONIBLE->value,
                    'status_transaction_cible' => HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
                    'string_in_response' => '{"status":"ok","message":"Le status de la transaction a \u00e9t\u00e9 modifi\u00e9e"}',
                ]
            ],
            [
                [
                    'user_role' => UserRole::Archiviste,
                    'status_transaction_cree' => HeliosStatus::ERREUR_LORS_DE_L_ENVOI_SAE->value,
                    'status_transaction_cible' => HeliosStatus::ACCEPTE_PAR_SAE->value,
                    'string_in_response' => '{"status":"ok","message":"Le status de la transaction a \u00e9t\u00e9 modifi\u00e9e"}',
                ]
            ],
            [
                [
                    'user_role' => UserRole::Archiviste,
                    'status_transaction_cree' => HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
                    'status_transaction_cible' => HeliosStatus::ERREUR_LORS_DE_L_ENVOI_SAE->value,
                    'string_in_response' => '{"status":"ok","message":"Le status de la transaction a \u00e9t\u00e9 modifi\u00e9e"}',
                ]
            ],
            [
                [
                    'user_role' => UserRole::Archiviste,
                    'status_transaction_cree' => HeliosStatus::ENVOYE_AU_SAE->value,
                    'status_transaction_cible' => HeliosStatus::ACCEPTE_PAR_SAE->value,
                    'string_in_response' => '{"status":"ok","message":"Le status de la transaction a \u00e9t\u00e9 modifi\u00e9e"}',
                ]
            ],
            [
                [
                    'user_role' => UserRole::Archiviste,
                    'status_transaction_cree' => HeliosStatus::ENVOYE_AU_SAE->value,
                    'status_transaction_cible' => HeliosStatus::TRANSMIS->value,
                    'string_in_response' => '{"status":"error","error-message":"Impossible de changer le status de la transaction"}',
                ]
            ],
            [
                [
                    'user_role' => UserRole::Archiviste,
                    'status_transaction_cree' => HeliosStatus::INFORMATION_DISPONIBLE->value,
                    'status_transaction_cible' => HeliosStatus::ACCEPTE_PAR_SAE->value,
                    'string_in_response' => '{"status":"error","error-message":"Impossible de changer le status de la transaction"}',
                ]
            ],
            [
                [
                    'user_role' => UserRole::Utilisateur,
                    'status_transaction_cree' => HeliosStatus::INFORMATION_DISPONIBLE->value,
                    'status_transaction_cible' => HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
                    'string_in_response' => '{"status":"error","error-message":"Acc\u00e8s refus\u00e9"}',
                ]
            ],
            [
                [
                    'user_role' => UserRole::AdministrateurCollectivite,
                    'status_transaction_cree' => HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
                    'status_transaction_cible' => HeliosStatus::ACCEPTE_PAR_SAE->value,
                    'string_in_response' => '{"status":"ok","message":"Le status de la transaction a \u00e9t\u00e9 modifi\u00e9e"}',
                ]
            ],
            [
                [
                    'user_role' => UserRole::AdministrateurGroupe,
                    'status_transaction_cree' => HeliosStatus::INFORMATION_DISPONIBLE->value,
                    'status_transaction_cible' => HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
                    'string_in_response' => '{"status":"error","error-message":"Impossible de changer le status de la transaction"}',
                ]
            ],
        ];
    }

    /**
     * @dataProvider dataProvider
     */
    public function testShouldChangeStatus($data): void
    {
        $this->setUserWithRole($data['user_role']);

        $transactionId = $this->createTransaction(
            1,
            $data['status_transaction_cree'],
        );

        $_POST['api'] = 1;
        $_POST['transaction_id'] = $transactionId;
        $_POST['status_id'] = $data['status_transaction_cible'];

        $client = $this->client;
        $client->request(
            'POST',
            '/modules/helios/helios_transac_change_status_sae.php',
            [
                'api' => 1,
                'transaction_id' => $transactionId,
                'status_id' => $data['status_transaction_cible'],
            ],
        );

        $response = $client->getResponse();

        static::assertStringContainsString($data['string_in_response'], $response->getContent());
    }

    public function testRefusesToChangeStatusOfTransactionOfAnotherAuthority(): void
    {
        $userOfAnotherAuthority = 51;
        $transactionId = $this->createTransaction(2, HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value);
        $this->getSQLQuery()->query('UPDATE helios_transactions SET user_id = ? WHERE id = ?', $userOfAnotherAuthority, $transactionId);
        $this->setUserWithRole(UserRole::AdministrateurCollectivite);
        $postedData = ['api' => 1, 'transaction_id' => $transactionId, 'status_id' => HeliosStatus::ACCEPTE_PAR_SAE->value];
        $_POST = $postedData;

        $this->client->request('POST', '/modules/helios/helios_transac_change_status_sae.php', $postedData);

        static::assertStringContainsString(
            '{"status":"error","error-message":"Acc\u00e8s refus\u00e9"}',
            $this->client->getResponse()->getContent()
        );
        static::assertSame(
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            $this->heliosTransactionsSQL->getLastStatusInfo($transactionId)['status_id']
        );
    }
}
