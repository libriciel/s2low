<?php

namespace IntegrationTests\EndpointActeAPI;

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2low\Enum\ActesStatus;
use S2low\Repository\ActesTransactionRepository;
use S2low\Services\Actes\ActesStatusChange;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;

class CloseTransactionTest extends S2lowIntegrationTestCase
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

    public function changeStatusProvider(): array
    {
        return [
            [
                'valid',
                'OK'
            ],
            [
                'invalid',
                'OK'
            ],
            [
                'fgdg',
                'KO'
            ],
        ];
    }

    /**
     * @dataProvider changeStatusProvider
     */
    public function testShouldReturnOk($status, $responseMsg): void
    {
        $transactionId = $this->createTransaction(ActesStatus::ACQUITTEMENT_RECU->value);

        $api = 1;
        $_POST['api'] = $api;
        $_POST['id'] = $transactionId;
        $_POST['status'] = $status;


        $this->setUserWithRole(UserRole::Utilisateur);
        $client = $this->client;
        $client->request('POST', '/modules/actes/actes_transac_close.php', [
            'api' => $api,
            'id' => $transactionId,
            'status' => $status,
        ]);

        $response = $client->getResponse();
        $content = explode("\n", trim($response->getContent()));

        static::assertSame($responseMsg, $content[0]);
    }
}
