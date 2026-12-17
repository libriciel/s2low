<?php

declare(strict_types=1);

use S2lowLegacy\Class\actes\TransactionSQL;

final class ActesTransactionObjectReadsTest extends S2lowTestCase
{
    private const int UNKNOWN_TRANSACTION_ID = 2147483000;
    private const string INIT_ERROR = "::init - Résultat incorrect pour l'initialisation de l'entité";
    private const string WORKFLOW_SQL = 'SELECT id, status_id, date, message FROM actes_transactions_workflow WHERE transaction_id=? ORDER BY date, id ASC';

    public function testInitLoadsEveryDataObjectFieldFromTheRowWithItsType(): void
    {
        $transactionId = $this->insertTransaction("'1.2.3'", 4);
        $transaction = new ActesTransaction();
        $transaction->setId($transactionId);

        self::assertTrue($transaction->init());
        self::assertSame($this->rowFields($transactionId), $this->objectFields($transaction));
        self::assertSame(4, $transaction->get('last_status_id'));
    }

    public function testInitSplitsTheClassificationIntoItsCodes(): void
    {
        $transaction = new ActesTransaction($this->insertTransaction("'1.2.3'", 4));

        self::assertTrue($transaction->init());
        self::assertSame(['1', '2', '3', null, null], $this->classificationCodes($transaction));
    }

    public function testInitLoadsNullColumnsAsNull(): void
    {
        $transactionId = $this->insertTransaction('NULL', null);
        $transaction = new ActesTransaction($transactionId);

        self::assertTrue($transaction->init());
        self::assertSame($this->rowFields($transactionId), $this->objectFields($transaction));
        self::assertNull($transaction->get('last_status_id'));
        self::assertSame(['', null, null, null, null], $this->classificationCodes($transaction));
    }

    public function testInitOfAnUnknownTransactionFailsWithTheLegacyMessage(): void
    {
        $transaction = new ActesTransaction(self::UNKNOWN_TRANSACTION_ID);

        self::assertFalse($transaction->init());
        self::assertSame(self::INIT_ERROR, $transaction->getErrorMsg());
    }

    public function testInitWithoutIdFails(): void
    {
        self::assertFalse((new ActesTransaction())->init());
    }

    public function testGetCurrentMessageReturnsNullWithAWarningWithoutHistory(): void
    {
        $transaction = new ActesTransaction($this->insertTransaction("'1.1'", 3));
        $warnings = [];
        set_error_handler(static function (int $level, string $warning) use (&$warnings): bool {
            $warnings[] = $warning;

            return true;
        }, E_WARNING);
        try {
            $message = $transaction->getCurrentMesssage();
        } finally {
            restore_error_handler();
        }

        self::assertNull($message);
        self::assertSame(['Trying to access array offset on false'], $warnings);
    }

    public function testGetCurrentMessageWithoutIdIsFalse(): void
    {
        self::assertFalse((new ActesTransaction())->getCurrentMesssage());
    }

    public function testGetCurrentStatusWithoutIdIsFalse(): void
    {
        self::assertFalse((new ActesTransaction())->getCurrentStatus());
    }

    public function testFetchWorkflowReturnsTheHistoryInChronologicalOrder(): void
    {
        $transactionId = $this->insertTransactionWithHistory();

        self::assertSame(
            $this->getSQLQuery()->query(self::WORKFLOW_SQL, $transactionId),
            (new ActesTransaction($transactionId))->fetchWorkflow()
        );
    }

    public function testFetchWorkflowKeepsTheFirstNonEmptyHistoryItRead(): void
    {
        $transactionId = $this->insertTransactionWithHistory();
        $transaction = new ActesTransaction($transactionId);
        $firstRead = $transaction->fetchWorkflow();
        $this->insertHistory($transactionId, 4, '2020-03-12 10:05:00+01');

        self::assertSame($firstRead, $transaction->fetchWorkflow());
    }

    public function testFetchWorkflowReadsAgainWhileTheHistoryIsEmpty(): void
    {
        $transactionId = $this->insertTransaction("'1.1'", 3);
        $transaction = new ActesTransaction($transactionId);
        self::assertSame([], $transaction->fetchWorkflow());
        $this->insertHistory($transactionId, 4, '2020-03-12 10:05:00+01');

        self::assertCount(1, $transaction->fetchWorkflow());
    }

    public function testFetchWorkflowWithoutIdIsEmpty(): void
    {
        self::assertSame([], (new ActesTransaction())->fetchWorkflow());
    }

    public function testTransactionSqlFetchWorkflowReturnsTheSameHistory(): void
    {
        $transactionId = $this->insertTransactionWithHistory();

        self::assertSame(
            $this->getSQLQuery()->query(self::WORKFLOW_SQL, $transactionId),
            self::getContainer()->get(TransactionSQL::class)->fetchWorkflow($transactionId)
        );
    }

    private function insertTransaction(string $classificationLiteral, ?int $lastStatusId): int
    {
        $envelopeId = (int) $this->getSQLQuery()->queryOne(
            "INSERT INTO actes_envelopes(user_id, siren, department, submission_date) VALUES (13, '000000000', '034', '2020-03-10 10:00:00+01') RETURNING id"
        );

        return (int) $this->getSQLQuery()->queryOne(
            'INSERT INTO actes_transactions(envelope_id, last_status_id, user_id, authority_id, type, number, nature_code,'
            . ' nature_descr, subject, decision_date, unique_id, classification, classification_date, broadcasted, type_reponse)'
            . " VALUES (?, ?, 13, 1, '1', '2020-001', 1, 'Délibérations', 'Vote du budget', '2020-03-09',"
            . " '034-000000000-20200309-2020-001-DE', $classificationLiteral, '2019-01-01', true, 3) RETURNING id",
            $envelopeId,
            $lastStatusId
        );
    }

    private function insertTransactionWithHistory(): int
    {
        $transactionId = $this->insertTransaction("'1.1'", 3);
        $this->insertHistory($transactionId, 3, '2020-03-11 10:05:00+01');
        $this->insertHistory($transactionId, 1, '2020-03-10 10:05:00+01');
        $this->insertHistory($transactionId, 2, '2020-03-10 10:05:00+01');

        return $transactionId;
    }

    private function insertHistory(int $transactionId, int $statusId, string $date): void
    {
        $this->getSQLQuery()->query(
            'INSERT INTO actes_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, ?, ?)',
            $transactionId,
            $statusId,
            $date,
            "statut $statusId"
        );
    }

    private function dataObjectFields(): array
    {
        $dbFields = new ReflectionProperty(ActesTransaction::class, 'dbFields');

        return array_keys($dbFields->getValue(new ActesTransaction()));
    }

    private function rowFields(int $id): array
    {
        $row = $this->getSQLQuery()->queryOne('SELECT * FROM actes_transactions WHERE id=?', $id);
        $fields = [];
        foreach ($this->dataObjectFields() as $field) {
            $fields[$field] = $row[$field];
        }

        return $fields;
    }

    private function objectFields(ActesTransaction $transaction): array
    {
        $fields = [];
        foreach ($this->dataObjectFields() as $field) {
            $fields[$field] = $transaction->get($field);
        }

        return $fields;
    }

    private function classificationCodes(ActesTransaction $transaction): array
    {
        return array_map(
            static fn(int $level): mixed => $transaction->get("classif$level"),
            [1, 2, 3, 4, 5]
        );
    }
}
