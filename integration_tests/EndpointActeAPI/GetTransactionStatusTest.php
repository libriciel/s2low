<?php

namespace IntegrationTests\EndpointActeAPI;

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2low\Enum\ActesStatus;
use S2low\Repository\ActesTransactionRepository;
use S2low\Services\Actes\ActesStatusChange;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;

class GetTransactionStatusTest extends S2lowIntegrationTestCase
{
    use ActesUtilitiesTestTrait;

    private ?ActesTransactionsSQL $actesTransactionsSQL;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actesTransactionsSQL = new ActesTransactionsSQL(
            $this->sqlQuery,
            new ActesStatusChange($this->sqlQuery->getConnection()),
            new ActesTransactionRepository($this->sqlQuery->getConnection())
        );
    }

    protected function getActesTransactionsSQL(): ActesTransactionsSQL
    {
        return $this->actesTransactionsSQL;
    }

    protected function transactionStatusProvider(): array
    {
        return [
            [
                UserRole::Utilisateur,
                ActesStatus::ACQUITTEMENT_RECU->value,
                'Acquittement très officiel',
                null
            ],
            [
                UserRole::Utilisateur,
                ActesStatus::ACQUITTEMENT_RECU->value,
                'Numéro de transaction invalide',
                12314
            ],
            [
                UserRole::SuperAdministrateur,
                ActesStatus::ACQUITTEMENT_RECU->value,
                'KO',
                null
            ],
        ];
    }

    /**
     * @dataProvider transactionStatusProvider
     */
    public function testShouldReturnTransactionStatusCode(
        UserRole $userRole,
        $status,
        $shouldBeInHeader,
        $transactionId,
    ): void {
        if ($transactionId === null) {
            $transactionId = $this->createTransaction($status);
        }

        $_GET['transaction'] = $transactionId;


        $client = $this->client;
        $this->setUserWithRole($userRole);

        $client->request('GET', '/modules/actes/actes_transac_get_status.php', [
            'transaction' => $transactionId,
        ]);

        $response = $client->getResponse();

        static::assertStringContainsString($shouldBeInHeader, $response->getContent());
    }
}
