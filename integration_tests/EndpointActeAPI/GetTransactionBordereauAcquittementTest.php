<?php

namespace IntegrationTests\EndpointActeAPI;

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2low\Enum\ActesStatus;
use S2low\Repository\ActesTransactionRepository;
use S2low\Services\Actes\ActesStatusChange;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;

class GetTransactionBordereauAcquittementTest extends S2lowIntegrationTestCase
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

    public function testShouldReturnOk(): void
    {
        $transactionId = $this->createTransaction(ActesStatus::ACQUITTEMENT_RECU->value);

        $_GET['trans_id'] = $transactionId;

        $client = $this->client;
        $this->setUserWithRole(UserRole::Utilisateur);

        $client->request('GET', '/modules/actes/actes_create_pdf.php', [
            'trans_id' => $transactionId
        ]);

        $response = $client->getResponse();

        static::assertStringContainsString(
            "%PDF-1.3
3 0 obj
<</Type /Page
/Parent 1 0 R
/Resources 2 0 R
/Contents 4 0 R>>",
            $response->getContent()
        );
    }
}
