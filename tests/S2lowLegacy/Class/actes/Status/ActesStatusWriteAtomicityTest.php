<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use Exception;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowTestCase;

final class ActesStatusWriteAtomicityTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int TRANSMIS = 3;
    private const int ACQUITTEMENT_RECU = 4;
    private const string FLUX_RETOUR = '<actes:ARActe/>';
    private const string CHECK_VIOLATION_SQL_ERROR = '/SQLSTATE\\[23514\\]/';

    public function testUpdateStatusWritesNothingWhenTheCurrentStatusUpdateFails(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);
        $this->refuseCurrentStatus($transactionId, self::ACQUITTEMENT_RECU);

        try {
            self::getContainer()->get(ActesTransactionsSQL::class)
                ->updateStatus($transactionId, self::ACQUITTEMENT_RECU, 'Acquittement reçu', self::FLUX_RETOUR);
            self::fail("L'écriture du statut courant aurait dû échouer");
        } catch (Exception $exception) {
            self::assertMatchesRegularExpression(self::CHECK_VIOLATION_SQL_ERROR, $exception->getMessage());
        }

        self::assertSame([], $this->historyOf($transactionId));
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn($transactionId));
    }

    private function refuseCurrentStatus(int $transactionId, int $status): void
    {
        $this->connection()->executeStatement(
            "ALTER TABLE actes_transactions ADD CONSTRAINT test_refuse_current_status CHECK (id <> $transactionId OR last_status_id <> $status) NOT VALID"
        );
    }
}
