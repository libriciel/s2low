<?php

namespace IntegrationTests\EndpointActeAPI;

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2low\Repository\ActesTransactionRepository;
use S2low\Services\Actes\ActesStatusChange;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use Symfony\Component\HttpFoundation\Response;

class GetClassificationXMLTest extends S2lowIntegrationTestCase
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

    public function testShouldReturnXML(): void
    {
        $this->setUserWithRole(UserRole::Utilisateur);
        $api = 1;
        $_POST['api'] = $api;

        $client = $this->client;
        $client->request('POST', '/modules/actes/actes_classification_fetch.php', [
            'api' => $api,
        ]);

        $response = $client->getResponse();

        static::assertTrue($this->headerReturnXMLFile($response));
    }

    private function headerReturnXMLFile(Response $response): bool
    {
        return str_contains($response->getContent(), 'Content-type: text/xml');
    }
}
