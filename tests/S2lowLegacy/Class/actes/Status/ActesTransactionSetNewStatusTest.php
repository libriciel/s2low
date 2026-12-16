<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use ActesTransaction;
use Exception;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Class\actes\TypeTransaction;
use S2lowTestCase;

final class ActesTransactionSetNewStatusTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int POSTE = 1;
    private const int TRANSMIS = 3;
    private const int ACQUITTEMENT_RECU = 4;
    private const int ANNULE = 0;
    private const int EN_ATTENTE_D_ETRE_POSTEE = 17;
    private const int EN_ATTENTE_D_ETRE_SIGNEE = 18;
    private const int STATUS_ABSENT_FROM_TABLE = 99;
    private const int UNKNOWN_TRANSACTION_ID = 2147483000;

    private function existingActesTransaction(int $transactionId): ActesTransaction
    {
        $transaction = new ActesTransaction($transactionId);
        self::assertTrue($transaction->init());

        return $transaction;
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

    public function testWritesOneHistoryRowAndTheCurrentStatusColumn(): void
    {
        $transactionId = $this->insertTransaction(self::POSTE);
        $transaction = $this->existingActesTransaction($transactionId);

        $before = date('Y-m-d H:i:s');
        $result = $transaction->setNewStatus(self::TRANSMIS, 'Transmis à la main');
        $after = date('Y-m-d H:i:s');

        self::assertTrue($result);
        $history = $this->historyOf($transactionId);
        self::assertCount(1, $history);
        self::assertSame(self::TRANSMIS, $history[0]['status_id']);
        self::assertSame('Transmis à la main', $history[0]['message']);
        self::assertNull($history[0]['flux_retour']);
        self::assertWrittenBetween($before, $after, $history[0]['date']);
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn($transactionId));
    }

    public function testSuccessiveWritesAppendToTheHistoryAndTheLastOneBecomesCurrent(): void
    {
        $transactionId = $this->insertTransaction(self::POSTE);
        $transaction = $this->existingActesTransaction($transactionId);

        $transaction->setNewStatus(self::TRANSMIS, 'un');
        $transaction->setNewStatus(self::ACQUITTEMENT_RECU, 'deux');
        $transaction->setNewStatus(self::ANNULE, 'trois');

        self::assertSame([self::TRANSMIS, self::ACQUITTEMENT_RECU, self::ANNULE], $this->historyStatusesOf($transactionId));
        self::assertSame(self::ANNULE, $this->currentStatusColumn($transactionId));
    }

    public function testKeepsAMessageOf512MultibyteCharacters(): void
    {
        $transactionId = $this->insertTransaction(self::POSTE);
        $message = str_repeat('é', 512);

        $this->existingActesTransaction($transactionId)->setNewStatus(self::TRANSMIS, $message);

        self::assertSame($message, $this->historyOf($transactionId)[0]['message']);
    }

    public function testDoesNotTruncateAndFailsOnAMessageOf513Characters(): void
    {
        $transaction = $this->existingActesTransaction($this->insertTransaction(self::POSTE));

        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/SQLSTATE\[22001\]/');

        $transaction->setNewStatus(self::TRANSMIS, str_repeat('é', 513));
    }

    public function testStoresAnEmptyMessageAsEmptyString(): void
    {
        $transactionId = $this->insertTransaction(self::POSTE);

        $this->existingActesTransaction($transactionId)->setNewStatus(self::TRANSMIS, '');

        self::assertSame('', $this->historyOf($transactionId)[0]['message']);
    }

    public function testStoresANullMessageAsNull(): void
    {
        $transactionId = $this->insertTransaction(self::POSTE);

        $this->existingActesTransaction($transactionId)->setNewStatus(self::TRANSMIS, null);

        self::assertNull($this->historyOf($transactionId)[0]['message']);
    }

    public function testThrowsInsteadOfReturningFalseOnAStatusAbsentFromTheActesStatusTable(): void
    {
        $transaction = $this->existingActesTransaction($this->insertTransaction(self::POSTE));

        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/actes_transactions_workflow_status_id_fk/');

        $transaction->setNewStatus(self::STATUS_ABSENT_FROM_TABLE, 'hors liste');
    }

    public function testThrowsInsteadOfReturningFalseOnAnUnknownTransaction(): void
    {
        $transaction = new ActesTransaction(self::UNKNOWN_TRANSACTION_ID);

        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/actes_transactions_workflow_transaction_id_fk/');

        $transaction->setNewStatus(self::TRANSMIS, 'inconnue');
    }

    public function testSaveOfANewTransactionWritesThePostedStatus(): void
    {
        $transaction = $this->newCourrierSimple();

        self::assertTrue($transaction->save());

        $transactionId = (int)$transaction->getId();
        self::assertSame([self::POSTE], $this->historyStatusesOf($transactionId));
        self::assertSame('Dépôt initial', $this->historyOf($transactionId)[0]['message']);
        self::assertSame(self::POSTE, $this->currentStatusColumn($transactionId));
    }

    public function testSaveOfANewWaitingTransactionWritesTheWaitingToBePostedStatus(): void
    {
        $transaction = $this->newCourrierSimple();
        $transaction->setEnAttente(true);

        self::assertTrue($transaction->save());

        $transactionId = (int)$transaction->getId();
        self::assertSame([self::EN_ATTENTE_D_ETRE_POSTEE], $this->historyStatusesOf($transactionId));
        self::assertSame("Dépôt dans un état d'attente", $this->historyOf($transactionId)[0]['message']);
        self::assertSame(self::EN_ATTENTE_D_ETRE_POSTEE, $this->currentStatusColumn($transactionId));
    }

    public function testSaveOfANewTransactionWaitingForSignatureWritesTheWaitingToBeSignedStatus(): void
    {
        $transaction = $this->newCourrierSimple();
        $transaction->setEnAttenteDeSignature(true);

        self::assertTrue($transaction->save());

        $transactionId = (int)$transaction->getId();
        self::assertSame([self::EN_ATTENTE_D_ETRE_SIGNEE], $this->historyStatusesOf($transactionId));
        self::assertSame("En attente d'être signé", $this->historyOf($transactionId)[0]['message']);
        self::assertSame(self::EN_ATTENTE_D_ETRE_SIGNEE, $this->currentStatusColumn($transactionId));
    }

    public function testSaveOfAnExistingTransactionWritesBackTheCurrentStatusItLoaded(): void
    {
        $transactionId = $this->insertTransaction(self::POSTE, 2);
        $this->insertHistory($transactionId, self::POSTE, '2020-03-10 10:05:00+01');
        $transaction = $this->existingActesTransaction($transactionId);
        self::getContainer()->get(ActesTransactionsSQL::class)->updateStatus($transactionId, self::TRANSMIS, 'entre-temps');

        self::assertTrue($transaction->save());

        self::assertSame(self::POSTE, $this->currentStatusColumn($transactionId));
        self::assertSame([self::POSTE, self::TRANSMIS], $this->historyStatusesOf($transactionId));
    }
}
