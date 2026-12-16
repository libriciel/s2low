<?php

declare(strict_types=1);

namespace S2low\Tests\Services\Helios;

use Doctrine\DBAL\Connection;
use Exception;
use S2low\Services\Helios\HeliosStatusChange;
use S2lowTestCase;

final class HeliosStatusChangeTest extends S2lowTestCase
{
    private const int TRANSACTION_ID = 4700;
    private const int OTHER_TRANSACTION_ID = 4701;
    private const int UNKNOWN_TRANSACTION_ID = 4799;
    private const int POSTE = 1;
    private const int ATTENTE = 2;
    private const int TRANSMIS = 3;
    private const int ACQUITTE = 4;
    private const int REFUSE = 6;
    private const int STATUS_ABSENT_FROM_EVERY_LIST = 12;
    private const int MESSAGE_MAX_LENGTH = 512;
    private const string DATE_WITHOUT_FRACTIONAL_SECONDS = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}[+-]\d{2}(:\d{2})?$/';
    private const string INVALID_INTEGER_SQL_ERROR = '/SQLSTATE\\[22P02\\]/';
    private const string CHECK_VIOLATION_SQL_ERROR = '/SQLSTATE\\[23514\\]/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertTransaction(self::TRANSACTION_ID, self::TRANSMIS);
    }

    public function testChangeAppendsHistoryAndSetsTheCurrentStatus(): void
    {
        $before = time();

        $historyId = $this->statusChange()->change(self::TRANSACTION_ID, self::ACQUITTE, 'Acquittement reçu');

        $after = time();
        $history = $this->history(self::TRANSACTION_ID);
        self::assertCount(1, $history);
        self::assertSame($history[0]['id'], $historyId);
        self::assertSame(self::ACQUITTE, $history[0]['status_id']);
        self::assertSame('Acquittement reçu', $history[0]['message']);
        self::assertMatchesRegularExpression(self::DATE_WITHOUT_FRACTIONAL_SECONDS, $history[0]['date']);
        self::assertGreaterThanOrEqual($before, $history[0]['epoch']);
        self::assertLessThanOrEqual($after, $history[0]['epoch']);
        self::assertSame(self::ACQUITTE, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testChangeKeepsAMessageOf512Characters(): void
    {
        $message = str_repeat('a', self::MESSAGE_MAX_LENGTH);

        $this->statusChange()->change(self::TRANSACTION_ID, self::ACQUITTE, $message);

        self::assertSame($message, $this->history(self::TRANSACTION_ID)[0]['message']);
    }

    public function testChangeTruncatesAMultibyteMessageTo512Characters(): void
    {
        $this->statusChange()->change(self::TRANSACTION_ID, self::ACQUITTE, str_repeat('é', self::MESSAGE_MAX_LENGTH + 1));

        self::assertSame(str_repeat('é', self::MESSAGE_MAX_LENGTH), $this->history(self::TRANSACTION_ID)[0]['message']);
    }

    public function testChangeStoresAnEmptyMessage(): void
    {
        $this->statusChange()->change(self::TRANSACTION_ID, self::ACQUITTE, '');

        self::assertSame('', $this->history(self::TRANSACTION_ID)[0]['message']);
    }

    public function testChangeOfAnUnknownTransactionStillAppendsHistory(): void
    {
        $historyId = $this->statusChange()->change(self::UNKNOWN_TRANSACTION_ID, self::ACQUITTE, 'orphelin');

        $history = $this->history(self::UNKNOWN_TRANSACTION_ID);
        self::assertCount(1, $history);
        self::assertSame($history[0]['id'], $historyId);
        self::assertFalse($this->connection()->fetchOne('SELECT id FROM helios_transactions WHERE id = ?', [self::UNKNOWN_TRANSACTION_ID]));
    }

    public function testChangeAcceptsAStatusAbsentFromEveryList(): void
    {
        $this->statusChange()->change(self::TRANSACTION_ID, self::STATUS_ABSENT_FROM_EVERY_LIST, 'statut libre');

        self::assertSame(self::STATUS_ABSENT_FROM_EVERY_LIST, $this->currentStatusColumn(self::TRANSACTION_ID));
        self::assertSame(self::STATUS_ABSENT_FROM_EVERY_LIST, $this->history(self::TRANSACTION_ID)[0]['status_id']);
    }

    public function testChangeLeavesOtherTransactionsUntouched(): void
    {
        $this->insertTransaction(self::OTHER_TRANSACTION_ID, self::TRANSMIS);

        $this->statusChange()->change(self::TRANSACTION_ID, self::ACQUITTE, 'Acquittement reçu');

        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::OTHER_TRANSACTION_ID));
        self::assertSame([], $this->history(self::OTHER_TRANSACTION_ID));
    }

    public function testChangeWritesNothingWhenTheCurrentStatusUpdateFails(): void
    {
        $this->refuseCurrentStatus(self::TRANSACTION_ID, self::ACQUITTE);

        try {
            $this->statusChange()->change(self::TRANSACTION_ID, self::ACQUITTE, 'Acquittement reçu');
            self::fail("L'écriture du statut courant aurait dû échouer");
        } catch (Exception $exception) {
            self::assertMatchesRegularExpression(self::CHECK_VIOLATION_SQL_ERROR, $exception->getMessage());
        }

        self::assertSame([], $this->history(self::TRANSACTION_ID));
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testAFailedChangeInsideAnEnclosingTransactionKeepsTheEnclosingWrites(): void
    {
        $this->refuseCurrentStatus(self::TRANSACTION_ID, self::ACQUITTE);
        $this->insertTransaction(self::OTHER_TRANSACTION_ID, self::TRANSMIS);
        $this->connection()->beginTransaction();
        $this->statusChange()->change(self::OTHER_TRANSACTION_ID, self::ACQUITTE, 'écrit avant');

        try {
            $this->statusChange()->change(self::TRANSACTION_ID, self::ACQUITTE, 'Acquittement reçu');
            self::fail("L'écriture du statut courant aurait dû échouer");
        } catch (Exception $exception) {
            self::assertMatchesRegularExpression(self::CHECK_VIOLATION_SQL_ERROR, $exception->getMessage());
        }
        $this->connection()->commit();

        self::assertSame([], $this->history(self::TRANSACTION_ID));
        self::assertSame(self::ACQUITTE, $this->currentStatusColumn(self::OTHER_TRANSACTION_ID));
        self::assertCount(1, $this->history(self::OTHER_TRANSACTION_ID));
    }

    public function testResynchronizeFromHistoryCopiesTheLatestStatusByDate(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');
        $this->insertHistory(self::TRANSACTION_ID, self::POSTE, '2020-01-01 10:00:00+01');

        $status = $this->statusChange()->resynchronizeFromHistory(self::TRANSACTION_ID);

        self::assertSame(self::REFUSE, $status);
        self::assertSame(self::REFUSE, $this->currentStatusColumn(self::TRANSACTION_ID));
        self::assertCount(2, $this->history(self::TRANSACTION_ID));
    }

    public function testResynchronizeFromHistoryPrefersTheGreatestIdBetweenEqualDates(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');
        $this->insertHistory(self::TRANSACTION_ID, self::ATTENTE, '2020-01-02 10:00:00+01');

        $this->statusChange()->resynchronizeFromHistory(self::TRANSACTION_ID);

        self::assertSame(self::ATTENTE, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testResynchronizeFromHistoryLeavesOtherTransactionsUntouched(): void
    {
        $this->insertTransaction(self::OTHER_TRANSACTION_ID, self::TRANSMIS);
        $this->insertHistory(self::OTHER_TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');
        $this->insertHistory(self::TRANSACTION_ID, self::POSTE, '2020-01-02 10:00:00+01');

        $this->statusChange()->resynchronizeFromHistory(self::TRANSACTION_ID);

        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::OTHER_TRANSACTION_ID));
    }

    public function testResynchronizeFromHistoryWithoutHistoryFailsOnTheEmptyValue(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches(self::INVALID_INTEGER_SQL_ERROR);

        $this->statusChange()->resynchronizeFromHistory(self::TRANSACTION_ID);
    }

    private function statusChange(): HeliosStatusChange
    {
        return new HeliosStatusChange($this->connection());
    }

    private function connection(): Connection
    {
        return $this->getSQLQuery()->getConnection();
    }

    private function refuseCurrentStatus(int $transactionId, int $status): void
    {
        $this->connection()->executeStatement(
            "ALTER TABLE helios_transactions ADD CONSTRAINT test_refuse_current_status CHECK (id <> $transactionId OR last_status_id <> $status) NOT VALID"
        );
    }

    private function insertTransaction(int $id, int $lastStatus): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 10:00:00+01', ?)",
            [$id, $lastStatus]
        );
    }

    private function insertHistory(int $transactionId, int $status, string $date): void
    {
        $this->connection()->executeStatement(
            "INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, ?, 'historique')",
            [$transactionId, $status, $date]
        );
    }

    private function currentStatusColumn(int $transactionId): ?int
    {
        return $this->connection()->fetchOne('SELECT last_status_id FROM helios_transactions WHERE id = ?', [$transactionId]);
    }

    private function history(int $transactionId): array
    {
        return $this->connection()->fetchAllAssociative(
            'SELECT id, status_id, message, date, extract(epoch FROM date)::integer AS epoch'
            . ' FROM helios_transactions_workflow WHERE transaction_id = ? ORDER BY id',
            [$transactionId]
        );
    }
}
