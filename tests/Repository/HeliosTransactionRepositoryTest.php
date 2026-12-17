<?php

declare(strict_types=1);

namespace S2low\Tests\Repository;

use Doctrine\DBAL\Connection;
use S2low\Enum\HeliosStatus;
use S2low\Exceptions\TransactionNotFoundException;
use S2low\Exceptions\UnknownHeliosStatusException;
use S2low\Repository\HeliosTransactionRepository;
use S2lowTestCase;

final class HeliosTransactionRepositoryTest extends S2lowTestCase
{
    private const int TRANSACTION_ID = 4800;
    private const int TRANSACTION_WITHOUT_HISTORY_ID = 4801;
    private const int UNKNOWN_TRANSACTION_ID = 4899;
    private const int STATUS_ABSENT_FROM_THE_ENUM = 12;
    private const string LATEST_DATE = '2020-01-02 10:00:00+01';
    private const string EARLIER_DATE = '2020-01-01 10:00:00+01';

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertTransaction(self::TRANSACTION_ID, HeliosStatus::ACQUITTE->value);
        $this->insertTransaction(self::TRANSACTION_WITHOUT_HISTORY_ID, null);
    }

    public function testFindRowReturnsTheRowGetInfoReturned(): void
    {
        $row = $this->repository()->findRow(self::TRANSACTION_ID);

        self::assertSame($this->legacyGetInfo(self::TRANSACTION_ID), $row);
    }

    public function testFindRowKeepsNullColumns(): void
    {
        $row = $this->repository()->findRow(self::TRANSACTION_WITHOUT_HISTORY_ID);

        self::assertSame($this->legacyGetInfo(self::TRANSACTION_WITHOUT_HISTORY_ID), $row);
        self::assertNull($row['last_status_id']);
    }

    public function testFindRowOfAnUnknownTransactionReturnsNull(): void
    {
        self::assertNull($this->repository()->findRow(self::UNKNOWN_TRANSACTION_ID));
    }

    public function testCurrentStatusReadsTheColumnEvenWhenTheHistoryDiverges(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, HeliosStatus::TRANSMIS->value, self::LATEST_DATE);

        $status = $this->repository()->currentStatus(self::TRANSACTION_ID);

        self::assertSame(HeliosStatus::ACQUITTE, $status);
    }

    public function testCurrentStatusOfANullColumnIsNull(): void
    {
        self::assertNull($this->repository()->currentStatus(self::TRANSACTION_WITHOUT_HISTORY_ID));
    }

    public function testCurrentStatusOutsideTheEnumFailsWithTheTransactionAndTheValue(): void
    {
        $this->setCurrentStatusColumn(self::TRANSACTION_ID, self::STATUS_ABSENT_FROM_THE_ENUM);

        $this->expectException(UnknownHeliosStatusException::class);
        $this->expectExceptionMessage('Transaction Helios 4800 : statut 12 inconnu (last_status_id)');

        $this->repository()->currentStatus(self::TRANSACTION_ID);
    }

    public function testCurrentStatusOfAnUnknownTransactionFails(): void
    {
        $this->expectException(TransactionNotFoundException::class);
        $this->expectExceptionMessage('Transaction Helios 4899 introuvable');

        $this->repository()->currentStatus(self::UNKNOWN_TRANSACTION_ID);
    }

    public function testLatestHistoryEntryIsTheLatestDateThenTheGreatestId(): void
    {
        $latestDateId = $this->insertHistory(self::TRANSACTION_ID, HeliosStatus::TRANSMIS->value, self::LATEST_DATE);
        $this->insertHistory(self::TRANSACTION_ID, HeliosStatus::REFUSE->value, self::EARLIER_DATE);

        $entry = $this->repository()->latestHistoryEntry(self::TRANSACTION_ID);

        self::assertSame($latestDateId, $entry?->id);
        self::assertSame(HeliosStatus::TRANSMIS->value, $entry?->statusId);
        self::assertSame(HeliosStatus::TRANSMIS, $entry?->status());
    }

    public function testLatestHistoryEntryPrefersTheGreatestIdBetweenEqualDates(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, HeliosStatus::TRANSMIS->value, self::LATEST_DATE);
        $greatestId = $this->insertHistory(self::TRANSACTION_ID, HeliosStatus::REFUSE->value, self::LATEST_DATE);

        $entry = $this->repository()->latestHistoryEntry(self::TRANSACTION_ID);

        self::assertSame($greatestId, $entry?->id);
    }

    public function testLatestHistoryEntryRowIsTheLineGetLastStatusInfoReturned(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, HeliosStatus::TRANSMIS->value, self::LATEST_DATE);

        $entry = $this->repository()->latestHistoryEntry(self::TRANSACTION_ID);

        self::assertSame($this->legacyGetLastStatusInfo(self::TRANSACTION_ID), $entry?->toRow());
    }

    public function testLatestHistoryEntryOfATransactionWithoutHistoryIsNull(): void
    {
        self::assertNull($this->repository()->latestHistoryEntry(self::TRANSACTION_WITHOUT_HISTORY_ID));
    }

    public function testHistoryStatusOutsideTheEnumFailsWithTheTransactionTheEntryAndTheValue(): void
    {
        $historyId = $this->insertHistory(self::TRANSACTION_ID, self::STATUS_ABSENT_FROM_THE_ENUM, self::LATEST_DATE);
        $entry = $this->repository()->latestHistoryEntry(self::TRANSACTION_ID);

        $this->expectException(UnknownHeliosStatusException::class);
        $this->expectExceptionMessage(
            "Transaction Helios 4800 : statut 12 inconnu (helios_transactions_workflow $historyId)"
        );

        $entry?->status();
    }

    public function testAnUnknownHistoryStatusIsStillReadAsRaw(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, self::STATUS_ABSENT_FROM_THE_ENUM, self::LATEST_DATE);

        $entry = $this->repository()->latestHistoryEntry(self::TRANSACTION_ID);

        self::assertSame(self::STATUS_ABSENT_FROM_THE_ENUM, $entry?->statusId);
    }

    private function repository(): HeliosTransactionRepository
    {
        return new HeliosTransactionRepository($this->connection());
    }

    private function connection(): Connection
    {
        return $this->getSQLQuery()->getConnection();
    }

    private function legacyGetInfo(int $id): array
    {
        return $this->getSQLQuery()->queryOne('SELECT * FROM helios_transactions WHERE id=?', $id);
    }

    private function legacyGetLastStatusInfo(int $id): array
    {
        return $this->getSQLQuery()->queryOne(
            'SELECT * FROM helios_transactions_workflow WHERE transaction_id=? ORDER BY date DESC,id DESC LIMIT 1',
            $id
        );
    }

    private function insertTransaction(int $id, ?int $lastStatus): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 09:00:00+01', ?)",
            [$id, $lastStatus]
        );
    }

    private function setCurrentStatusColumn(int $id, int $status): void
    {
        $this->connection()->executeStatement(
            'UPDATE helios_transactions SET last_status_id = ? WHERE id = ?',
            [$status, $id]
        );
    }

    private function insertHistory(int $transactionId, int $status, string $date): int
    {
        return $this->connection()->fetchOne(
            "INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, ?, 'historique') RETURNING id",
            [$transactionId, $status, $date]
        );
    }
}
