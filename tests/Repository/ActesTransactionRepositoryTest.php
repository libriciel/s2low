<?php

declare(strict_types=1);

namespace S2low\Tests\Repository;

use Doctrine\DBAL\Connection;
use S2low\Enum\ActesStatus;
use S2low\Exceptions\TransactionNotFoundException;
use S2low\Exceptions\UnknownActesStatusException;
use S2low\Repository\ActesTransactionRepository;
use S2lowTestCase;

final class ActesTransactionRepositoryTest extends S2lowTestCase
{
    private const int UNKNOWN_TRANSACTION_ID = 2147483000;
    private const int STATUS_ABSENT_FROM_THE_ENUM = 99;
    private const string LATEST_DATE = '2020-03-11 10:05:00+01';
    private const string EARLIER_DATE = '2020-03-10 10:05:00+01';

    public function testFindRowReturnsTheRowGetInfoReturned(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::TRANSMIS->value);

        $row = $this->repository()->findRow($transactionId);

        self::assertSame($this->legacyGetInfo($transactionId), $row);
    }

    public function testFindRowKeepsNullColumns(): void
    {
        $transactionId = $this->insertTransaction(null);

        $row = $this->repository()->findRow($transactionId);

        self::assertSame($this->legacyGetInfo($transactionId), $row);
        self::assertNull($row['last_status_id']);
    }

    public function testFindRowOfAnUnknownTransactionReturnsNull(): void
    {
        self::assertNull($this->repository()->findRow(self::UNKNOWN_TRANSACTION_ID));
    }

    public function testCurrentStatusReadsTheColumnEvenWhenTheHistoryDiverges(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $this->insertHistory($transactionId, ActesStatus::TRANSMIS->value, self::LATEST_DATE);

        self::assertSame(ActesStatus::ENVOYE_AU_SAE, $this->repository()->currentStatus($transactionId));
    }

    public function testCurrentStatusOfANullColumnIsNull(): void
    {
        $transactionId = $this->insertTransaction(null);

        self::assertNull($this->repository()->currentStatus($transactionId));
    }

    public function testCurrentStatusOutsideTheEnumFailsWithTheTransactionAndTheValue(): void
    {
        $transactionId = $this->insertTransaction(self::STATUS_ABSENT_FROM_THE_ENUM);

        $this->expectException(UnknownActesStatusException::class);
        $this->expectExceptionMessage("Transaction Actes $transactionId : statut 99 inconnu (last_status_id)");

        $this->repository()->currentStatus($transactionId);
    }

    public function testCurrentStatusOfAnUnknownTransactionFails(): void
    {
        $this->expectException(TransactionNotFoundException::class);
        $this->expectExceptionMessage('Transaction Actes 2147483000 introuvable');

        $this->repository()->currentStatus(self::UNKNOWN_TRANSACTION_ID);
    }

    public function testLatestHistoryRowIsTheLatestDateThenTheGreatestId(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $latestDateId = $this->insertHistory($transactionId, ActesStatus::TRANSMIS->value, self::LATEST_DATE);
        $this->insertHistory($transactionId, ActesStatus::DOCUMENT_RECU->value, self::EARLIER_DATE);

        self::assertSame($latestDateId, $this->repository()->latestHistoryRow($transactionId)['id'] ?? null);
    }

    public function testLatestHistoryRowPrefersTheGreatestIdBetweenEqualDates(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $this->insertHistory($transactionId, ActesStatus::TRANSMIS->value, self::LATEST_DATE);
        $greatestId = $this->insertHistory($transactionId, ActesStatus::ACQUITTEMENT_RECU->value, self::LATEST_DATE);

        self::assertSame($greatestId, $this->repository()->latestHistoryRow($transactionId)['id'] ?? null);
    }

    public function testLatestHistoryRowIsTheLineGetLastStatusInfoReturnedWithItsFluxRetour(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $historyId = $this->insertHistory($transactionId, ActesStatus::ACQUITTEMENT_RECU->value, self::LATEST_DATE);
        $this->connection()->executeStatement(
            "UPDATE actes_transactions_workflow SET flux_retour = 'contenu du flux', flux_retour_texte = 'texte' WHERE id = ?",
            [$historyId]
        );

        $row = $this->withFluxRetourRead($this->repository()->latestHistoryRow($transactionId));

        self::assertSame($this->withFluxRetourRead($this->legacyGetLastStatusInfo($transactionId)), $row);
        self::assertSame('contenu du flux', $row['flux_retour'] ?? null);
    }

    public function testLatestHistoryRowPutsAnUndatedLineFirst(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $this->insertHistory($transactionId, ActesStatus::TRANSMIS->value, self::LATEST_DATE);
        $undatedId = $this->insertHistory($transactionId, ActesStatus::DOCUMENT_RECU->value, null);

        self::assertSame($undatedId, $this->repository()->latestHistoryRow($transactionId)['id'] ?? null);
        self::assertSame($undatedId, $this->legacyGetLastStatusInfo($transactionId)['id']);
    }

    public function testLatestHistoryRowOfATransactionWithoutHistoryIsNull(): void
    {
        self::assertNull($this->repository()->latestHistoryRow($this->insertTransaction(ActesStatus::TRANSMIS->value)));
    }

    public function testLatestDatedHistoryEntryIsTheLatestDateThenTheGreatestId(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $latestDateId = $this->insertHistory($transactionId, ActesStatus::TRANSMIS->value, self::LATEST_DATE, 'le plus récent');
        $this->insertHistory($transactionId, ActesStatus::DOCUMENT_RECU->value, self::EARLIER_DATE);

        $entry = $this->repository()->latestDatedHistoryEntry($transactionId);

        self::assertSame($latestDateId, $entry?->id);
        self::assertSame($transactionId, $entry?->transactionId);
        self::assertSame(ActesStatus::TRANSMIS->value, $entry?->statusId);
        self::assertSame(ActesStatus::TRANSMIS, $entry?->status());
        self::assertSame('le plus récent', $entry?->message);
    }

    public function testLatestDatedHistoryEntryPrefersTheGreatestIdBetweenEqualDates(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $this->insertHistory($transactionId, ActesStatus::TRANSMIS->value, self::LATEST_DATE);
        $greatestId = $this->insertHistory($transactionId, ActesStatus::ACQUITTEMENT_RECU->value, self::LATEST_DATE);

        self::assertSame($greatestId, $this->repository()->latestDatedHistoryEntry($transactionId)?->id);
    }

    public function testLatestDatedHistoryEntryIgnoresAnUndatedLineAsTheLegacyMaxDateRuleDid(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $datedId = $this->insertHistory($transactionId, ActesStatus::TRANSMIS->value, self::LATEST_DATE);
        $this->insertHistory($transactionId, ActesStatus::DOCUMENT_RECU->value, null);

        self::assertSame($datedId, $this->repository()->latestDatedHistoryEntry($transactionId)?->id);
        self::assertSame($datedId, $this->legacyMaxDateHistoryId($transactionId));
    }

    public function testLatestDatedHistoryEntryOfAnUndatedHistoryIsNull(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $this->insertHistory($transactionId, ActesStatus::DOCUMENT_RECU->value, null);

        self::assertNull($this->repository()->latestDatedHistoryEntry($transactionId));
        self::assertFalse($this->legacyMaxDateHistoryId($transactionId));
    }

    public function testLatestDatedHistoryEntryKeepsANullStatusAndANullMessage(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $this->connection()->executeStatement(
            'INSERT INTO actes_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, NULL, ?, NULL)',
            [$transactionId, self::LATEST_DATE]
        );

        $entry = $this->repository()->latestDatedHistoryEntry($transactionId);

        self::assertNull($entry?->statusId);
        self::assertNull($entry?->status());
        self::assertNull($entry?->message);
    }

    public function testLatestDatedHistoryEntryOfATransactionWithoutHistoryIsNull(): void
    {
        self::assertNull($this->repository()->latestDatedHistoryEntry($this->insertTransaction(ActesStatus::TRANSMIS->value)));
    }

    public function testHistoryStatusOutsideTheEnumFailsWithTheTransactionTheEntryAndTheValue(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::TRANSMIS->value);
        $historyId = $this->insertHistoryWithAStatusAbsentFromTheEnum($transactionId);
        $entry = $this->repository()->latestDatedHistoryEntry($transactionId);

        $this->expectException(UnknownActesStatusException::class);
        $this->expectExceptionMessage("Transaction Actes $transactionId : statut 99 inconnu (actes_transactions_workflow $historyId)");

        $entry?->status();
    }

    public function testAnUnknownHistoryStatusIsStillReadAsRaw(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::TRANSMIS->value);
        $this->insertHistoryWithAStatusAbsentFromTheEnum($transactionId);

        self::assertSame(self::STATUS_ABSENT_FROM_THE_ENUM, $this->repository()->latestDatedHistoryEntry($transactionId)?->statusId);
    }

    public function testHistoryIsTheWorkflowFetchedByTheLegacyClassesInChronologicalOrder(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::ENVOYE_AU_SAE->value);
        $this->insertHistory($transactionId, ActesStatus::TRANSMIS->value, self::LATEST_DATE, 'second');
        $this->insertHistory($transactionId, ActesStatus::POSTE->value, self::EARLIER_DATE, 'premier');
        $this->insertHistory($transactionId, ActesStatus::DOCUMENT_RECU->value, null, 'sans date');

        $history = $this->repository()->history($transactionId);

        self::assertSame($this->legacyFetchWorkflow($transactionId), $history);
        self::assertSame(['premier', 'second', 'sans date'], array_column($history, 'message'));
    }

    public function testHistoryOfATransactionWithoutHistoryIsEmpty(): void
    {
        self::assertSame([], $this->repository()->history($this->insertTransaction(ActesStatus::TRANSMIS->value)));
    }

    private function repository(): ActesTransactionRepository
    {
        return new ActesTransactionRepository($this->connection());
    }

    private function connection(): Connection
    {
        return $this->getSQLQuery()->getConnection();
    }

    private function legacyGetInfo(int $id): array
    {
        return $this->getSQLQuery()->queryOne('SELECT * FROM actes_transactions WHERE id=?', $id);
    }

    private function legacyGetLastStatusInfo(int $id): array
    {
        return $this->getSQLQuery()->queryOne(
            'SELECT * FROM actes_transactions_workflow WHERE transaction_id=? ORDER BY date DESC,id DESC LIMIT 1',
            $id
        );
    }

    private function legacyMaxDateHistoryId(int $id): int|false
    {
        return $this->connection()->fetchOne(
            'SELECT id FROM actes_transactions_workflow atw WHERE date = ( SELECT MAX(date) FROM actes_transactions_workflow atw2 WHERE atw2.transaction_id = atw.transaction_id) AND transaction_id = ? ORDER BY atw.id DESC LIMIT 1',
            [$id]
        );
    }

    private function legacyFetchWorkflow(int $id): array
    {
        return $this->getSQLQuery()->query(
            'SELECT id, status_id, date, message FROM actes_transactions_workflow WHERE transaction_id= ? ORDER BY date, id ASC',
            $id
        );
    }

    private function withFluxRetourRead(?array $row): ?array
    {
        if ($row !== null && is_resource($row['flux_retour'])) {
            $row['flux_retour'] = stream_get_contents($row['flux_retour']);
        }

        return $row;
    }

    private function insertTransaction(?int $lastStatusId): int
    {
        $envelopeId = (int) $this->connection()->fetchOne(
            "INSERT INTO actes_envelopes(user_id, siren, department, submission_date) VALUES (13, '000000000', '034', '2020-03-10 10:00:00+01') RETURNING id"
        );

        return (int) $this->connection()->fetchOne(
            <<<SQL
                INSERT INTO actes_transactions(envelope_id, last_status_id, user_id, authority_id, type, number, nature_code, decision_date, unique_id, classification)
                VALUES (?, ?, 13, 1, '1', '2020-001', 1, '2020-03-09', '034-000000000-20200309-2020-001-DE', '1.1')
                RETURNING id
                SQL,
            [$envelopeId, $lastStatusId]
        );
    }

    private function insertHistory(int $transactionId, int $statusId, ?string $date, string $message = 'historique'): int
    {
        return (int) $this->connection()->fetchOne(
            'INSERT INTO actes_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, ?, ?) RETURNING id',
            [$transactionId, $statusId, $date, $message]
        );
    }

    private function insertHistoryWithAStatusAbsentFromTheEnum(int $transactionId): int
    {
        $this->connection()->executeStatement(
            "INSERT INTO actes_status(id, name) VALUES (?, 'statut absent de l''enum')",
            [self::STATUS_ABSENT_FROM_THE_ENUM]
        );

        return $this->insertHistory($transactionId, self::STATUS_ABSENT_FROM_THE_ENUM, self::LATEST_DATE);
    }
}
