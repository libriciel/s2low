<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use ActesTransaction;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowTestCase;

final class ActesCurrentStatusReadersTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int TRANSMIS = 3;
    private const int ACQUITTEMENT_RECU = 4;
    private const int DOCUMENT_RECU = 7;
    private const int ENVOYE_AU_SAE = 12;

    private function actesTransactionsSQL(): ActesTransactionsSQL
    {
        return self::getContainer()->get(ActesTransactionsSQL::class);
    }

    private function initializedActesTransaction(int $transactionId): ActesTransaction
    {
        $transaction = new ActesTransaction($transactionId);
        self::assertTrue($transaction->init());

        return $transaction;
    }

    private function transactionWhoseColumnHistoryDateAndHistoryIdDisagree(): int
    {
        $transactionId = $this->insertTransaction(self::ENVOYE_AU_SAE);
        $this->insertHistory($transactionId, self::TRANSMIS, '2020-03-11 10:05:00+01', 'le plus récent');
        $this->insertHistory($transactionId, self::DOCUMENT_RECU, '2020-03-10 10:05:00+01', 'le plus grand id');

        return $transactionId;
    }

    private function transactionWithTwoHistoryRowsAtTheSameDate(): int
    {
        $transactionId = $this->insertTransaction(self::ENVOYE_AU_SAE);
        $this->insertHistory($transactionId, self::TRANSMIS, '2020-03-11 10:05:00+01', 'premier');
        $this->insertHistory($transactionId, self::ACQUITTEMENT_RECU, '2020-03-11 10:05:00+01', 'second');

        return $transactionId;
    }

    public function testGetInfoReadsTheColumn(): void
    {
        $transactionId = $this->transactionWhoseColumnHistoryDateAndHistoryIdDisagree();

        self::assertSame(self::ENVOYE_AU_SAE, $this->actesTransactionsSQL()->getInfo($transactionId)['last_status_id']);
    }

    public function testActesTransactionInitReadsTheColumn(): void
    {
        $transactionId = $this->transactionWhoseColumnHistoryDateAndHistoryIdDisagree();

        self::assertSame(self::ENVOYE_AU_SAE, $this->initializedActesTransaction($transactionId)->get('last_status_id'));
    }

    public function testGetLastStatusInfoReadsTheMostRecentHistoryDate(): void
    {
        $transactionId = $this->transactionWhoseColumnHistoryDateAndHistoryIdDisagree();

        $statusInfo = $this->actesTransactionsSQL()->getLastStatusInfo($transactionId);

        self::assertSame(self::TRANSMIS, $statusInfo['status_id']);
        self::assertSame('le plus récent', $statusInfo['message']);
    }

    public function testGetLastStatusInfoBreaksADateTieByTheGreatestId(): void
    {
        $transactionId = $this->transactionWithTwoHistoryRowsAtTheSameDate();

        self::assertSame(self::ACQUITTEMENT_RECU, $this->actesTransactionsSQL()->getLastStatusInfo($transactionId)['status_id']);
    }

    public function testGetLastStatusInfoReturnsFalseWithoutHistory(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);

        self::assertFalse($this->actesTransactionsSQL()->getLastStatusInfo($transactionId));
    }

    public function testActesTransactionGetCurrentStatusReadsTheMostRecentHistoryDate(): void
    {
        $transactionId = $this->transactionWhoseColumnHistoryDateAndHistoryIdDisagree();

        self::assertSame(self::TRANSMIS, $this->initializedActesTransaction($transactionId)->getCurrentStatus());
    }

    public function testActesTransactionGetCurrentStatusBreaksADateTieByTheGreatestId(): void
    {
        $transactionId = $this->transactionWithTwoHistoryRowsAtTheSameDate();

        self::assertSame(self::ACQUITTEMENT_RECU, $this->initializedActesTransaction($transactionId)->getCurrentStatus());
    }

    public function testActesTransactionGetCurrentStatusReturnsNullWithAWarningWithoutHistory(): void
    {
        $transaction = $this->initializedActesTransaction($this->insertTransaction(self::TRANSMIS));
        $warnings = [];

        $status = self::callCollectingWarnings(static fn(): mixed => $transaction->getCurrentStatus(), $warnings);

        self::assertNull($status);
        self::assertSame(['Trying to access array offset on false'], $warnings);
    }

    public function testActesTransactionGetCurrentMessageReadsTheMostRecentHistoryDate(): void
    {
        $transactionId = $this->transactionWhoseColumnHistoryDateAndHistoryIdDisagree();

        self::assertSame('le plus récent', $this->initializedActesTransaction($transactionId)->getCurrentMesssage());
    }

    public function testGetlaststatusforidReadsTheGreatestHistoryId(): void
    {
        $transactionId = $this->transactionWhoseColumnHistoryDateAndHistoryIdDisagree();

        self::assertSame(self::DOCUMENT_RECU, $this->actesTransactionsSQL()->getlaststatusforid($transactionId));
    }

    public function testGetlaststatusforidReturnsNullWithAWarningWithoutHistory(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);
        $warnings = [];

        $status = self::callCollectingWarnings(
            fn(): mixed => $this->actesTransactionsSQL()->getlaststatusforid($transactionId),
            $warnings
        );

        self::assertNull($status);
        self::assertSame(['Undefined array key 0'], $warnings);
    }

    public function testGetLastTransactionWorkflowInfoReadsTheGreatestHistoryId(): void
    {
        $transactionId = $this->transactionWhoseColumnHistoryDateAndHistoryIdDisagree();

        $workflowInfo = $this->actesTransactionsSQL()->getLastTransactionWorkflowInfo($transactionId);

        self::assertSame(self::DOCUMENT_RECU, $workflowInfo['status_id']);
        self::assertSame('le plus grand id', $workflowInfo['message']);
    }

    public function testGetLastTransactionWorkflowInfoReturnsFalseWithoutHistory(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);

        self::assertFalse($this->actesTransactionsSQL()->getLastTransactionWorkflowInfo($transactionId));
    }
}
