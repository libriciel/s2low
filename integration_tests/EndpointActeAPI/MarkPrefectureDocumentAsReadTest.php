<?php

namespace IntegrationTests\EndpointActeAPI;

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2low\Enum\ActesStatus;
use S2low\Repository\ActesTransactionRepository;
use S2low\Services\Actes\ActesStatusChange;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;

class MarkPrefectureDocumentAsReadTest extends S2lowIntegrationTestCase
{
    use ActesUtilitiesTestTrait;

    private ?ActesTransactionsSQL $actesTransactionsSQL;
    private const DEMANDE_PIECES_COMPLEMENTAIRES = 3;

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
        $transactionId = $this->createTransactionOfType(
            ActesStatus::ACQUITTEMENT_RECU->value,
            self::DEMANDE_PIECES_COMPLEMENTAIRES
        );

        $_GET['transaction_id'] = '$transactionId';


        $client = $this->client;
        $this->setUserWithRole(UserRole::Utilisateur);
        $client->request('GET', '/modules/actes/api/document_prefecture_mark_as_read.php', [
            'transaction_id' => $transactionId,
        ]);

        $response = $client->getResponse();
        $content = explode("\n", trim($response->getContent()));

        static::assertSame('{"result":"ok"}', $content[0]);
    }
}
