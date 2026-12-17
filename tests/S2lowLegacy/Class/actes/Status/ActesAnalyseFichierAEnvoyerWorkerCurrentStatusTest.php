<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use S2low\Exceptions\UnknownActesStatusException;
use S2lowLegacy\Class\actes\ActesAnalyseFichierAEnvoyerWorker;
use S2lowTestCase;

final class ActesAnalyseFichierAEnvoyerWorkerCurrentStatusTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int POSTE = 1;
    private const int STATUS_ABSENT_FROM_THE_ENUM = 99;

    public function testAnalyseFichierAEnvoyerWorkerFindsNoWorkOnANullCurrentStatus(): void
    {
        $transactionId = $this->insertTransaction(null);

        self::assertFalse($this->analyseFichierAEnvoyerWorker()->isDataValid($this->envelopeOf($transactionId)));
    }

    public function testAnalyseFichierAEnvoyerWorkerFailsOnACurrentStatusOutsideTheEnumWithTheTransactionAndTheValue(): void
    {
        $transactionId = $this->insertTransaction(self::STATUS_ABSENT_FROM_THE_ENUM);

        $this->expectException(UnknownActesStatusException::class);
        $this->expectExceptionMessage("Transaction Actes $transactionId : statut 99 inconnu (last_status_id)");

        $this->analyseFichierAEnvoyerWorker()->isDataValid($this->envelopeOf($transactionId));
    }

    public function testAnalyseFichierAEnvoyerWorkerDoesNotReadTheStatusesAfterAPostedTransaction(): void
    {
        $postedTransactionId = $this->insertTransaction(self::POSTE);
        $envelopeId = $this->envelopeOf($postedTransactionId);
        $this->insertTransactionInEnvelope($envelopeId, self::STATUS_ABSENT_FROM_THE_ENUM);

        self::assertTrue($this->analyseFichierAEnvoyerWorker()->isDataValid($envelopeId));
    }

    private function envelopeOf(int $transactionId): int
    {
        return (int) $this->connection()->fetchOne('SELECT envelope_id FROM actes_transactions WHERE id = ?', [$transactionId]);
    }

    private function insertTransactionInEnvelope(int $envelopeId, int $lastStatusId): void
    {
        $this->connection()->executeStatement(
            "INSERT INTO actes_transactions(envelope_id, last_status_id, user_id, authority_id, type) VALUES (?, ?, 13, 1, '1')",
            [$envelopeId, $lastStatusId]
        );
    }

    private function analyseFichierAEnvoyerWorker(): ActesAnalyseFichierAEnvoyerWorker
    {
        return self::getContainer()->get(ActesAnalyseFichierAEnvoyerWorker::class);
    }
}
