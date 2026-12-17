<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use ActesTransaction;
use Exception;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Class\actes\TypeTransaction;
use S2lowTestCase;

final class ActesStatusWriteAtomicityTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int POSTE = 1;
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

    public function testSetNewStatusWritesNothingWhenTheCurrentStatusUpdateFails(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);
        $this->refuseCurrentStatus($transactionId, self::ACQUITTEMENT_RECU);
        $transaction = new ActesTransaction($transactionId);
        self::assertTrue($transaction->init());

        try {
            $transaction->setNewStatus(self::ACQUITTEMENT_RECU, 'Acquittement reçu');
            self::fail("L'écriture du statut courant aurait dû échouer");
        } catch (Exception $exception) {
            self::assertMatchesRegularExpression(self::CHECK_VIOLATION_SQL_ERROR, $exception->getMessage());
        }

        self::assertSame([], $this->historyOf($transactionId));
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn($transactionId));
    }

    public function testAFailedStatusWriteDuringSaveLeavesNoHistoryAndTheSaveTransactionUsable(): void
    {
        $this->connection()->executeStatement(
            'ALTER TABLE actes_transactions ADD CONSTRAINT test_refuse_posted_status CHECK (last_status_id IS DISTINCT FROM ' . self::POSTE . ') NOT VALID'
        );
        $transaction = $this->newCourrierSimple();
        $nestingLevelBeforeSave = $this->connection()->getTransactionNestingLevel();

        try {
            $transaction->save();
            self::fail("L'écriture du statut courant aurait dû échouer");
        } catch (Exception $exception) {
            self::assertMatchesRegularExpression(self::CHECK_VIOLATION_SQL_ERROR, $exception->getMessage());
        }

        $historyOfTheSavedTransaction = $this->historyOf((int)$transaction->getId());
        $this->connection()->rollBack();
        self::assertSame($nestingLevelBeforeSave, $this->connection()->getTransactionNestingLevel());
        self::assertSame([], $historyOfTheSavedTransaction);
    }

    private function newCourrierSimple(): ActesTransaction
    {
        $envelopeId = (int)$this->connection()->fetchOne(
            "INSERT INTO actes_envelopes(user_id, siren, department) VALUES (13, '000000000', '034') RETURNING id"
        );
        $transaction = new ActesTransaction();
        $transaction->setType(TypeTransaction::CourrierSimple);
        $transaction->set('envelope_id', $envelopeId);
        $transaction->set('user_id', 13);
        $transaction->set('authority_id', 1);
        $transaction->set('xmlFileName', 'courrier.xml');
        $transaction->set('xmlFilesize', 10);

        return $transaction;
    }

    private function refuseCurrentStatus(int $transactionId, int $status): void
    {
        $this->connection()->executeStatement(
            "ALTER TABLE actes_transactions ADD CONSTRAINT test_refuse_current_status CHECK (id <> $transactionId OR last_status_id <> $status) NOT VALID"
        );
    }
}
