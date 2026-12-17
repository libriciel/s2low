<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use S2low\Exceptions\UnknownActesStatusException;
use S2lowLegacy\Class\actes\ActesEnvoiFichierWorker;
use S2lowTestCase;

final class ActesEnvoiFichierWorkerCurrentStatusTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int STATUS_ABSENT_FROM_THE_ENUM = 99;

    public function testEnvoiFichierWorkerStopsWithoutSendingOnANullCurrentStatus(): void
    {
        $transactionId = $this->insertTransaction(null);

        self::assertFalse($this->envoiFichierWorker()->work($this->envelopeOf($transactionId)));
        self::assertTrue($this->testHandler->hasErrorThatContains(
            "La transaction $transactionId à poster n'est pas en attente de transmission : état  trouvé"
        ));
        self::assertSame([], $this->historyOf($transactionId));
    }

    public function testEnvoiFichierWorkerFailsOnACurrentStatusOutsideTheEnumWithTheTransactionAndTheValue(): void
    {
        $transactionId = $this->insertTransaction(self::STATUS_ABSENT_FROM_THE_ENUM);

        $this->expectException(UnknownActesStatusException::class);
        $this->expectExceptionMessage("Transaction Actes $transactionId : statut 99 inconnu (last_status_id)");

        $this->envoiFichierWorker()->work($this->envelopeOf($transactionId));
    }

    private function envelopeOf(int $transactionId): int
    {
        return (int) $this->connection()->fetchOne('SELECT envelope_id FROM actes_transactions WHERE id = ?', [$transactionId]);
    }

    private function envoiFichierWorker(): ActesEnvoiFichierWorker
    {
        self::getContainer()->set('logger', $this->logger);

        return self::getContainer()->get(ActesEnvoiFichierWorker::class);
    }
}
