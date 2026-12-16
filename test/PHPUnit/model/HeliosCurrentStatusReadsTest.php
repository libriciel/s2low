<?php

declare(strict_types=1);

use S2lowLegacy\Model\HeliosTransactionsSQL;

final class HeliosCurrentStatusReadsTest extends S2lowTestCase
{
    private const int TRANSACTION_ID = 4600;
    private const int TRANSACTION_WITHOUT_HISTORY_ID = 4601;
    private const int STATUS_IN_COLUMN = 4;
    private const int STATUS_OF_THE_LATEST_DATE = 2;
    private const int STATUS_OF_THE_GREATEST_ID = 6;
    private const string LATEST_DATE = '2020-01-02 10:00:00+01';
    private const string EARLIER_DATE = '2020-01-01 10:00:00+01';
    private const string MESSAGE_OF_THE_LATEST_DATE = 'date la plus récente';

    private int $latestDateHistoryId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertTransaction(self::TRANSACTION_ID);
        $this->insertTransaction(self::TRANSACTION_WITHOUT_HISTORY_ID);
        $this->latestDateHistoryId = $this->insertHistory(
            self::STATUS_OF_THE_LATEST_DATE,
            self::LATEST_DATE,
            self::MESSAGE_OF_THE_LATEST_DATE
        );
        $this->insertHistory(self::STATUS_OF_THE_GREATEST_ID, self::EARLIER_DATE, 'identifiant le plus grand');
    }

    public function testGetInfoReadsTheColumn(): void
    {
        $info = $this->heliosTransactionsSQL()->getInfo(self::TRANSACTION_ID);

        self::assertSame(self::STATUS_IN_COLUMN, $info['last_status_id']);
    }

    public function testGetLatestStatusIdReadsTheHistoryByDateThenId(): void
    {
        $status = $this->heliosTransactionsSQL()->getLatestStatusId(self::TRANSACTION_ID);

        self::assertSame(self::STATUS_OF_THE_LATEST_DATE, $status);
    }

    public function testGetLastStatusInfoReadsTheWholeHistoryLineByDateThenId(): void
    {
        $line = $this->heliosTransactionsSQL()->getLastStatusInfo(self::TRANSACTION_ID);

        self::assertSame(
            [
                'id' => $this->latestDateHistoryId,
                'transaction_id' => self::TRANSACTION_ID,
                'status_id' => self::STATUS_OF_THE_LATEST_DATE,
                'date' => self::LATEST_DATE,
                'message' => self::MESSAGE_OF_THE_LATEST_DATE,
            ],
            $line
        );
    }

    public function testWorkflowGetCurrentStatusIdReadsTheHistoryByDateThenId(): void
    {
        $status = HeliosTransactionWorkflow::getCurrentStatusId(self::TRANSACTION_ID);

        self::assertSame(self::STATUS_OF_THE_LATEST_DATE, $status);
    }

    public function testWorkflowGetCurrentStatusReadsTheMessageOfTheHistoryByDateThenId(): void
    {
        $message = HeliosTransactionWorkflow::getCurrentStatus(self::TRANSACTION_ID);

        self::assertSame(self::MESSAGE_OF_THE_LATEST_DATE, $message);
    }

    public function testTransactionGetCurrentStatusReadsTheHistoryByDateThenId(): void
    {
        $transaction = new HeliosTransaction(self::TRANSACTION_ID);

        $status = $transaction->getCurrentStatus();

        self::assertSame(self::STATUS_OF_THE_LATEST_DATE, $status);
    }

    public function testEveryHistoryReadPrefersTheGreatestIdBetweenEqualDates(): void
    {
        $this->insertHistory(self::STATUS_OF_THE_GREATEST_ID, self::LATEST_DATE, 'même date, identifiant plus grand');

        self::assertSame(
            [
                'getLatestStatusId' => self::STATUS_OF_THE_GREATEST_ID,
                'getLastStatusInfo' => self::STATUS_OF_THE_GREATEST_ID,
                'HeliosTransactionWorkflow::getCurrentStatusId' => self::STATUS_OF_THE_GREATEST_ID,
                'HeliosTransactionWorkflow::getCurrentStatus' => 'même date, identifiant plus grand',
                'HeliosTransaction::getCurrentStatus' => self::STATUS_OF_THE_GREATEST_ID,
            ],
            [
                'getLatestStatusId' => $this->heliosTransactionsSQL()->getLatestStatusId(self::TRANSACTION_ID),
                'getLastStatusInfo' => $this->heliosTransactionsSQL()->getLastStatusInfo(self::TRANSACTION_ID)['status_id'],
                'HeliosTransactionWorkflow::getCurrentStatusId' => HeliosTransactionWorkflow::getCurrentStatusId(self::TRANSACTION_ID),
                'HeliosTransactionWorkflow::getCurrentStatus' => HeliosTransactionWorkflow::getCurrentStatus(self::TRANSACTION_ID),
                'HeliosTransaction::getCurrentStatus' => (new HeliosTransaction(self::TRANSACTION_ID))->getCurrentStatus(),
            ]
        );
    }

    public function testHistoryReadsOfATransactionWithoutHistoryReturnFalse(): void
    {
        self::assertSame(
            [
                'getLatestStatusId' => false,
                'getLastStatusInfo' => false,
                'HeliosTransactionWorkflow::getCurrentStatusId' => false,
                'HeliosTransactionWorkflow::getCurrentStatus' => false,
            ],
            [
                'getLatestStatusId' => $this->heliosTransactionsSQL()->getLatestStatusId(self::TRANSACTION_WITHOUT_HISTORY_ID),
                'getLastStatusInfo' => $this->heliosTransactionsSQL()->getLastStatusInfo(self::TRANSACTION_WITHOUT_HISTORY_ID),
                'HeliosTransactionWorkflow::getCurrentStatusId' => HeliosTransactionWorkflow::getCurrentStatusId(self::TRANSACTION_WITHOUT_HISTORY_ID),
                'HeliosTransactionWorkflow::getCurrentStatus' => HeliosTransactionWorkflow::getCurrentStatus(self::TRANSACTION_WITHOUT_HISTORY_ID),
            ]
        );
    }

    private function heliosTransactionsSQL(): HeliosTransactionsSQL
    {
        return self::getContainer()->get(HeliosTransactionsSQL::class);
    }

    private function insertTransaction(int $id): void
    {
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 09:00:00+01', ?)",
            $id,
            self::STATUS_IN_COLUMN
        );
    }

    private function insertHistory(int $status, string $date, string $message): int
    {
        return $this->getSQLQuery()->queryOne(
            'INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, ?, ?) RETURNING id',
            self::TRANSACTION_ID,
            $status,
            $date,
            $message
        );
    }
}
