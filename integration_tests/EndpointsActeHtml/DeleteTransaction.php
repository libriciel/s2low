<?php

namespace IntegrationTests\EndpointsActeHtml;

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2lowLegacy\Class\actes\ActesStatusSQL;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Class\LegacyObjectsManager;

class DeleteTransaction extends S2lowIntegrationTestCase
{
    use ActesUtilitiesTestTrait;

    private ?ActesTransactionsSQL $actesTransactionsSQL;

    protected function setUp(): void
    {
        $this->setUpWithoutDeletingObjectInstancier();
        $this->actesTransactionsSQL = LegacyObjectsManager::getLegacyObjectInstancier()->get(ActesTransactionsSQL::class);
    }

    protected function getActesTransactionsSQL(): ActesTransactionsSQL
    {
        return $this->actesTransactionsSQL;
    }

    public function testShouldDeleteTransaction(): void
    {
        $client = $this->getAuthenticatedClientWithUserLoggedAs(UserRole::SuperAdministrateur);

        $transactionId = $this->createTransaction(ActesStatusSQL::STATUS_TRANSMIS);

        $_POST['id'] = $transactionId;
        $client->request('GET', 'modules/actes/actes_transac_delete.php');

        static::assertTrue($this->transactionIsDeleted($transactionId));
    }

    private function transactionIsDeleted($transactionId): bool
    {
        $transaction = $this->getActesTransactionsSQL()->getInfo($transactionId);

        return $transaction == false;
    }
}
