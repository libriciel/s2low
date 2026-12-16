<?php

declare(strict_types=1);

use S2lowLegacy\Model\HeliosTransactionsSQL;

final class HeliosStatusWritePrimitivesTest extends S2lowTestCase
{
    private const int TRANSACTION_ID = 4500;
    private const int OTHER_TRANSACTION_ID = 4501;
    private const int UNKNOWN_TRANSACTION_ID = 4599;
    private const int POSTE = 1;
    private const int ATTENTE = 2;
    private const int TRANSMIS = 3;
    private const int ACQUITTE = 4;
    private const int REFUSE = 6;
    private const int STATUS_ABSENT_FROM_EVERY_LIST = 12;
    private const int MESSAGE_MAX_LENGTH = 512;
    private const string DATE_WITHOUT_FRACTIONAL_SECONDS = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}[+-]\d{2}(:\d{2})?$/';
    private const string INVALID_INTEGER_SQL_ERROR = '/SQLSTATE\\[22P02\\]/';
    private const string RECEIVED_MESSAGE = 'Fichier bien reçu par la plate-forme S2low';

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertTransaction(self::TRANSACTION_ID, self::TRANSMIS);
    }

    public function testUpdateStatusAppendsHistoryAndSetsCurrentStatus(): void
    {
        $before = time();

        $returnedId = $this->heliosTransactionsSQL()->updateStatus(self::TRANSACTION_ID, self::ACQUITTE, 'Acquittement reçu');

        $after = time();
        $history = $this->history(self::TRANSACTION_ID);
        self::assertCount(1, $history);
        self::assertSame($history[0]['id'], $returnedId);
        self::assertSame(self::ACQUITTE, $history[0]['status_id']);
        self::assertSame('Acquittement reçu', $history[0]['message']);
        self::assertMatchesRegularExpression(self::DATE_WITHOUT_FRACTIONAL_SECONDS, $history[0]['date']);
        self::assertGreaterThanOrEqual($before, $history[0]['epoch']);
        self::assertLessThanOrEqual($after, $history[0]['epoch']);
        self::assertSame(self::ACQUITTE, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testUpdateStatusKeepsAMessageOf512Characters(): void
    {
        $message = str_repeat('a', self::MESSAGE_MAX_LENGTH);

        $this->heliosTransactionsSQL()->updateStatus(self::TRANSACTION_ID, self::ACQUITTE, $message);

        self::assertSame($message, $this->history(self::TRANSACTION_ID)[0]['message']);
    }

    public function testUpdateStatusTruncatesAMessageOf513CharactersTo512(): void
    {
        $this->heliosTransactionsSQL()->updateStatus(
            self::TRANSACTION_ID,
            self::ACQUITTE,
            str_repeat('a', self::MESSAGE_MAX_LENGTH) . 'b'
        );

        self::assertSame(str_repeat('a', self::MESSAGE_MAX_LENGTH), $this->history(self::TRANSACTION_ID)[0]['message']);
    }

    public function testUpdateStatusTruncatesAMultibyteMessageByCharacters(): void
    {
        $this->heliosTransactionsSQL()->updateStatus(
            self::TRANSACTION_ID,
            self::ACQUITTE,
            str_repeat('é', self::MESSAGE_MAX_LENGTH + 1)
        );

        self::assertSame(str_repeat('é', self::MESSAGE_MAX_LENGTH), $this->history(self::TRANSACTION_ID)[0]['message']);
    }

    public function testUpdateStatusStoresAnEmptyMessage(): void
    {
        $this->heliosTransactionsSQL()->updateStatus(self::TRANSACTION_ID, self::ACQUITTE, '');

        self::assertSame('', $this->history(self::TRANSACTION_ID)[0]['message']);
        self::assertSame(self::ACQUITTE, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testUpdateStatusOfAnUnknownTransactionStillAppendsHistory(): void
    {
        $returnedId = $this->heliosTransactionsSQL()->updateStatus(self::UNKNOWN_TRANSACTION_ID, self::ACQUITTE, 'orphelin');

        $history = $this->history(self::UNKNOWN_TRANSACTION_ID);
        self::assertCount(1, $history);
        self::assertSame($history[0]['id'], $returnedId);
        self::assertSame(self::ACQUITTE, $history[0]['status_id']);
        self::assertFalse($this->heliosTransactionsSQL()->getInfo(self::UNKNOWN_TRANSACTION_ID));
    }

    public function testUpdateStatusAcceptsAStatusAbsentFromEveryList(): void
    {
        $this->heliosTransactionsSQL()->updateStatus(self::TRANSACTION_ID, self::STATUS_ABSENT_FROM_EVERY_LIST, 'statut libre');

        self::assertSame(self::STATUS_ABSENT_FROM_EVERY_LIST, $this->currentStatusColumn(self::TRANSACTION_ID));
        self::assertSame(self::STATUS_ABSENT_FROM_EVERY_LIST, $this->history(self::TRANSACTION_ID)[0]['status_id']);
    }

    public function testSuccessiveUpdateStatusKeepHistoryOrderAndTheLastStatus(): void
    {
        $firstId = $this->heliosTransactionsSQL()->updateStatus(self::TRANSACTION_ID, self::POSTE, 'premier');
        $secondId = $this->heliosTransactionsSQL()->updateStatus(self::TRANSACTION_ID, self::ATTENTE, 'deuxième');
        $thirdId = $this->heliosTransactionsSQL()->updateStatus(self::TRANSACTION_ID, self::TRANSMIS, 'troisième');

        self::assertGreaterThan($firstId, $secondId);
        self::assertGreaterThan($secondId, $thirdId);
        self::assertSame(
            [[self::POSTE, 'premier'], [self::ATTENTE, 'deuxième'], [self::TRANSMIS, 'troisième']],
            array_map(
                static fn (array $line): array => [$line['status_id'], $line['message']],
                $this->history(self::TRANSACTION_ID)
            )
        );
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testUpdateStatusLeavesOtherTransactionsUntouched(): void
    {
        $this->insertTransaction(self::OTHER_TRANSACTION_ID, self::TRANSMIS);

        $this->heliosTransactionsSQL()->updateStatus(self::TRANSACTION_ID, self::ACQUITTE, 'Acquittement reçu');

        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::OTHER_TRANSACTION_ID));
        self::assertSame([], $this->history(self::OTHER_TRANSACTION_ID));
    }

    public function testSetLastStatusIdCopiesTheLatestHistoryStatusByDateIntoTheColumn(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');
        $this->insertHistory(self::TRANSACTION_ID, self::POSTE, '2020-01-01 10:00:00+01');

        $this->heliosTransactionsSQL()->setLastStatusId(self::TRANSACTION_ID);

        self::assertSame(self::REFUSE, $this->currentStatusColumn(self::TRANSACTION_ID));
        self::assertCount(2, $this->history(self::TRANSACTION_ID));
    }

    public function testSetLastStatusIdPrefersTheGreatestIdBetweenEqualDates(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');
        $this->insertHistory(self::TRANSACTION_ID, self::ATTENTE, '2020-01-02 10:00:00+01');

        $this->heliosTransactionsSQL()->setLastStatusId(self::TRANSACTION_ID);

        self::assertSame(self::ATTENTE, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testSetLastStatusIdLeavesOtherTransactionsUntouched(): void
    {
        $this->insertTransaction(self::OTHER_TRANSACTION_ID, self::TRANSMIS);
        $this->insertHistory(self::OTHER_TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');
        $this->insertHistory(self::TRANSACTION_ID, self::POSTE, '2020-01-02 10:00:00+01');

        $this->heliosTransactionsSQL()->setLastStatusId(self::TRANSACTION_ID);

        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::OTHER_TRANSACTION_ID));
    }

    public function testUpdateLastStatusIdFillsOnlyEmptyColumnsAndPrintsThem(): void
    {
        $this->getSQLQuery()->query('UPDATE helios_transactions SET last_status_id = NULL WHERE id = ?', self::TRANSACTION_ID);
        $this->insertHistory(self::TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');
        $this->insertHistory(self::TRANSACTION_ID, self::POSTE, '2020-01-01 10:00:00+01');
        $this->insertTransaction(self::OTHER_TRANSACTION_ID, self::TRANSMIS);
        $this->insertHistory(self::OTHER_TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');

        $printed = $this->printedBy(fn () => $this->heliosTransactionsSQL()->updateLastStatusId());

        self::assertSame(self::TRANSACTION_ID . ' : ' . self::REFUSE . "\n", $printed);
        self::assertSame(self::REFUSE, $this->currentStatusColumn(self::TRANSACTION_ID));
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::OTHER_TRANSACTION_ID));
    }

    public function testSetLastStatusIdWithoutHistoryFailsOnTheEmptyValue(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches(self::INVALID_INTEGER_SQL_ERROR);

        $this->heliosTransactionsSQL()->setLastStatusId(self::TRANSACTION_ID);
    }

    public function testUpdateLastStatusIdFailsOnAnEmptyColumnWithoutHistory(): void
    {
        $this->getSQLQuery()->query('UPDATE helios_transactions SET last_status_id = NULL WHERE id = ?', self::TRANSACTION_ID);
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches(self::INVALID_INTEGER_SQL_ERROR);

        $this->printedBy(fn () => $this->heliosTransactionsSQL()->updateLastStatusId());
    }

    public function testUpdateLastStatusIdPrintsNothingWhenNoColumnIsEmpty(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');

        $printed = $this->printedBy(fn () => $this->heliosTransactionsSQL()->updateLastStatusId());

        self::assertSame('', $printed);
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testWorkflowSaveThenSetLastStatusIdWritesThePostedStatus(): void
    {
        $this->getSQLQuery()->query('UPDATE helios_transactions SET last_status_id = 14 WHERE id = ?', self::TRANSACTION_ID);
        $before = time();

        $workflow = new HeliosTransactionWorkflow();
        $workflow->set('transaction_id', self::TRANSACTION_ID);
        $workflow->set('status_id', self::POSTE);
        $workflow->set('message', self::RECEIVED_MESSAGE);
        $workflow->set('date', date('Y-m-d H:i:s'));
        $saved = $workflow->save(true);
        $this->heliosTransactionsSQL()->setLastStatusId(self::TRANSACTION_ID);

        $after = time();
        self::assertTrue($saved);
        $history = $this->history(self::TRANSACTION_ID);
        self::assertCount(1, $history);
        self::assertSame(self::POSTE, $history[0]['status_id']);
        self::assertSame(self::RECEIVED_MESSAGE, $history[0]['message']);
        self::assertMatchesRegularExpression(self::DATE_WITHOUT_FRACTIONAL_SECONDS, $history[0]['date']);
        self::assertGreaterThanOrEqual($before, $history[0]['epoch']);
        self::assertLessThanOrEqual($after, $history[0]['epoch']);
        self::assertSame(self::POSTE, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testWorkflowSaveAloneDoesNotTouchTheCurrentStatus(): void
    {
        $workflow = new HeliosTransactionWorkflow();
        $workflow->set('transaction_id', self::TRANSACTION_ID);
        $workflow->set('status_id', self::POSTE);
        $workflow->set('message', self::RECEIVED_MESSAGE);
        $workflow->set('date', date('Y-m-d H:i:s'));

        $workflow->save(true);

        self::assertCount(1, $this->history(self::TRANSACTION_ID));
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::TRANSACTION_ID));
    }

    public function testInitOfTheTransactionDataObjectReadsTheCurrentStatusColumn(): void
    {
        $this->insertHistory(self::TRANSACTION_ID, self::REFUSE, '2020-01-02 10:00:00+01');
        $transaction = new HeliosTransaction(self::TRANSACTION_ID);

        $initialized = $transaction->init();

        self::assertTrue($initialized);
        self::assertSame(self::TRANSMIS, $transaction->get('last_status_id'));
    }

    public function testSaveOfAnInitializedTransactionDataObjectWritesBackItsStaleCurrentStatus(): void
    {
        $transaction = new HeliosTransaction(self::TRANSACTION_ID);
        $transaction->init();
        $this->heliosTransactionsSQL()->updateStatus(self::TRANSACTION_ID, self::ACQUITTE, 'Acquittement reçu');

        $saved = $transaction->save();

        self::assertTrue($saved);
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn(self::TRANSACTION_ID));
        self::assertSame(self::ACQUITTE, $this->history(self::TRANSACTION_ID)[0]['status_id']);
    }

    private function printedBy(callable $action): string
    {
        ob_start();
        try {
            $action();
        } finally {
            $printed = ob_get_clean();
        }
        return $printed;
    }

    private function heliosTransactionsSQL(): HeliosTransactionsSQL
    {
        return self::getContainer()->get(HeliosTransactionsSQL::class);
    }

    private function insertTransaction(int $id, int $lastStatus): void
    {
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 10:00:00+01', ?)",
            $id,
            $lastStatus
        );
    }

    private function insertHistory(int $transactionId, int $status, string $date): void
    {
        $this->getSQLQuery()->query(
            "INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, ?, 'historique')",
            $transactionId,
            $status,
            $date
        );
    }

    private function currentStatusColumn(int $transactionId): ?int
    {
        return $this->getSQLQuery()->queryOne(
            'SELECT last_status_id FROM helios_transactions WHERE id = ?',
            $transactionId
        );
    }

    private function history(int $transactionId): array
    {
        return $this->getSQLQuery()->query(
            'SELECT id, status_id, message, date, extract(epoch FROM date)::integer AS epoch'
            . ' FROM helios_transactions_workflow WHERE transaction_id = ? ORDER BY id',
            $transactionId
        );
    }
}
