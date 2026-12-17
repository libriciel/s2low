<?php

declare(strict_types=1);

namespace S2low\Tests\Services\Actes;

use Exception;
use S2low\DTO\ActesStatusHistoryEntry;
use S2low\Services\Actes\ActesStatusChange;
use S2low\Tests\S2lowLegacy\Class\actes\Status\ActesStatusTestData;
use S2lowTestCase;

final class ActesStatusChangeTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int POSTE = 1;
    private const int TRANSMIS = 3;
    private const int ACQUITTEMENT_RECU = 4;
    private const int STATUS_ABSENT_FROM_TABLE = 99;
    private const int UNKNOWN_TRANSACTION_ID = 2147483000;
    private const string FLUX_RETOUR = "<?xml version=\"1.0\"?>\n<actes:ARActe/>\x00\xff";
    private const string CHECK_VIOLATION_SQL_ERROR = '/SQLSTATE\\[23514\\]/';
    private const string STRING_TOO_LONG_SQL_ERROR = '/SQLSTATE\\[22001\\]/';

    public function testChangeAppendsHistoryAndSetsTheCurrentStatus(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);

        $before = date('Y-m-d H:i:s');
        $historyId = $this->statusChange()->change($transactionId, self::ACQUITTEMENT_RECU, ActesStatusHistoryEntry::writtenNow('Acquittement reçu'));
        $after = date('Y-m-d H:i:s');

        $history = $this->historyOf($transactionId);
        self::assertCount(1, $history);
        self::assertSame($history[0]['id'], $historyId);
        self::assertSame(self::ACQUITTEMENT_RECU, $history[0]['status_id']);
        self::assertSame('Acquittement reçu', $history[0]['message']);
        self::assertNull($history[0]['flux_retour']);
        self::assertWrittenBetween($before, $after, $history[0]['date']);
        self::assertSame(self::ACQUITTEMENT_RECU, $this->currentStatusColumn($transactionId));
    }

    public function testChangeStoresTheGivenDate(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);

        $this->statusChange()->change($transactionId, self::ACQUITTEMENT_RECU, ActesStatusHistoryEntry::writtenNow('daté')->at('2017-07-01'));

        self::assertSame('2017-07-01 00:00:00+02', $this->historyOf($transactionId)[0]['date']);
    }

    public function testChangeLetsPostgresqlReadTheGivenDate(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);
        $entry = ActesStatusHistoryEntry::writtenNow('daté')->at('2017-07-01 10:00:00.123456+00');

        $this->statusChange()->change($transactionId, self::ACQUITTEMENT_RECU, $entry);

        self::assertSame('2017-07-01 12:00:00.123456+02', $this->historyOf($transactionId)[0]['date']);
    }

    public function testChangeStoresTheFluxRetourAsBytes(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);

        $this->statusChange()->change($transactionId, self::ACQUITTEMENT_RECU, ActesStatusHistoryEntry::writtenNow('Acquittement reçu')->withFluxRetour(self::FLUX_RETOUR));

        self::assertSame(self::FLUX_RETOUR, $this->historyOf($transactionId)[0]['flux_retour']);
    }

    public function testChangeStoresANullMessageAsNull(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);

        $this->statusChange()->change($transactionId, self::ACQUITTEMENT_RECU, ActesStatusHistoryEntry::writtenNow(null));

        self::assertNull($this->historyOf($transactionId)[0]['message']);
    }

    public function testChangeDoesNotTruncateTheMessage(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);

        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches(self::STRING_TOO_LONG_SQL_ERROR);

        $this->statusChange()->change($transactionId, self::ACQUITTEMENT_RECU, ActesStatusHistoryEntry::writtenNow(str_repeat('é', 513)));
    }

    public function testChangeRefusesAStatusAbsentFromTheTable(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);

        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/actes_transactions_workflow_status_id_fk/');

        $this->statusChange()->change($transactionId, self::STATUS_ABSENT_FROM_TABLE, ActesStatusHistoryEntry::writtenNow('hors liste'));
    }

    public function testChangeRefusesAnUnknownTransaction(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/actes_transactions_workflow_transaction_id_fk/');

        $this->statusChange()->change(self::UNKNOWN_TRANSACTION_ID, self::POSTE, ActesStatusHistoryEntry::writtenNow('orphelin'));
    }

    public function testChangeLeavesOtherTransactionsUntouched(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);
        $otherTransactionId = $this->insertTransaction(self::TRANSMIS);

        $this->statusChange()->change($transactionId, self::ACQUITTEMENT_RECU, ActesStatusHistoryEntry::writtenNow('Acquittement reçu'));

        self::assertSame(self::TRANSMIS, $this->currentStatusColumn($otherTransactionId));
        self::assertSame([], $this->historyOf($otherTransactionId));
    }

    public function testChangeWritesNothingWhenTheCurrentStatusUpdateFails(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);
        $this->refuseCurrentStatus($transactionId, self::ACQUITTEMENT_RECU);

        try {
            $this->statusChange()->change($transactionId, self::ACQUITTEMENT_RECU, ActesStatusHistoryEntry::writtenNow('Acquittement reçu')->withFluxRetour(self::FLUX_RETOUR));
            self::fail("L'écriture du statut courant aurait dû échouer");
        } catch (Exception $exception) {
            self::assertMatchesRegularExpression(self::CHECK_VIOLATION_SQL_ERROR, $exception->getMessage());
        }

        self::assertSame([], $this->historyOf($transactionId));
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn($transactionId));
    }

    public function testAFailedChangeInsideAnEnclosingTransactionKeepsTheEnclosingWrites(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);
        $otherTransactionId = $this->insertTransaction(self::TRANSMIS);
        $this->refuseCurrentStatus($transactionId, self::ACQUITTEMENT_RECU);
        $this->connection()->beginTransaction();
        $this->statusChange()->change($otherTransactionId, self::ACQUITTEMENT_RECU, ActesStatusHistoryEntry::writtenNow('écrit avant'));

        try {
            $this->statusChange()->change($transactionId, self::ACQUITTEMENT_RECU, ActesStatusHistoryEntry::writtenNow('Acquittement reçu')->withFluxRetour(self::FLUX_RETOUR));
            self::fail("L'écriture du statut courant aurait dû échouer");
        } catch (Exception $exception) {
            self::assertMatchesRegularExpression(self::CHECK_VIOLATION_SQL_ERROR, $exception->getMessage());
        }
        $this->connection()->commit();

        self::assertSame([], $this->historyOf($transactionId));
        self::assertSame(self::ACQUITTEMENT_RECU, $this->currentStatusColumn($otherTransactionId));
        self::assertCount(1, $this->historyOf($otherTransactionId));
    }

    private function statusChange(): ActesStatusChange
    {
        return new ActesStatusChange($this->connection());
    }

    private function refuseCurrentStatus(int $transactionId, int $status): void
    {
        $this->connection()->executeStatement(
            "ALTER TABLE actes_transactions ADD CONSTRAINT test_refuse_current_status CHECK (id <> $transactionId OR last_status_id <> $status) NOT VALID"
        );
    }
}
