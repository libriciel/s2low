<?php

namespace IntegrationTests\EndpointActeAPI;

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2low\Enum\ActesStatus;
use S2low\Repository\ActesTransactionRepository;
use S2low\Services\Actes\ActesStatusChange;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;

class GetUnreadPrefectureDocumentsTest extends S2lowIntegrationTestCase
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

    public function testShouldListUnreadPrefectureDocuments(): void
    {
        $this->createTransactionOfType(ActesStatus::ACQUITTEMENT_RECU->value, self::DEMANDE_PIECES_COMPLEMENTAIRES);
        $this->createTransactionOfType(ActesStatus::VALIDE->value, self::DEMANDE_PIECES_COMPLEMENTAIRES);


        $client = $this->client;
        $this->setUserWithRole(UserRole::Utilisateur);

        $client->request('GET', '/modules/actes/api/list_document_prefecture.php');

        $response = $client->getResponse();
        $contentArray = json_decode($response->getContent(), true);

        foreach ($contentArray as $document) {
            static::assertArrayHasKey('id', $document);
            static::assertArrayHasKey('type', $document);
            static::assertArrayHasKey('number', $document);
            static::assertArrayHasKey('unique_id', $document);
            static::assertArrayHasKey('last_status_id', $document);
            static::assertArrayHasKey('related_transaction_id', $document);
        }
    }
}
