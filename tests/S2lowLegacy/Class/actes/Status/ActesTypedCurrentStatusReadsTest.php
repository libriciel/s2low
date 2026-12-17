<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use PastellConfigurationTestTrait;
use S2low\Exceptions\UnknownActesStatusException;
use S2lowLegacy\Class\actes\ActesArchiveControler;
use S2lowLegacy\Class\actes\ActesPrepareEnvoiSAE;
use S2lowTestCase;

final class ActesTypedCurrentStatusReadsTest extends S2lowTestCase
{
    use ActesStatusTestData;
    use PastellConfigurationTestTrait;

    private const int STATUS_ABSENT_FROM_THE_ENUM = 99;
    private const string NOT_ARCHIVABLE = "Impossible d'archiver une transaction qui n'est pas en état « Acquittement reçu » ou « Validé ».";

    public function testPrepareEnvoiSaeRefusesANullCurrentStatusAsBefore(): void
    {
        $this->configurePastell();
        $transactionId = $this->insertTransaction(null);
        $prepareEnvoiSAE = self::getContainer()->get(ActesPrepareEnvoiSAE::class);

        self::assertFalse($prepareEnvoiSAE->setArchiveEnAttenteEnvoiSEA(13, $transactionId, false));
        self::assertSame(self::NOT_ARCHIVABLE, $prepareEnvoiSAE->getLastError());
        self::assertSame([], $this->historyOf($transactionId));
    }

    public function testPrepareEnvoiSaeRefusesACurrentStatusOutsideTheEnumWithTheTransactionAndTheValue(): void
    {
        $this->configurePastell();
        $transactionId = $this->insertTransaction(self::STATUS_ABSENT_FROM_THE_ENUM);
        $prepareEnvoiSAE = self::getContainer()->get(ActesPrepareEnvoiSAE::class);

        self::assertFalse($prepareEnvoiSAE->setArchiveEnAttenteEnvoiSEA(13, $transactionId, false));
        self::assertSame(
            "Transaction Actes $transactionId : statut 99 inconnu (last_status_id)",
            $prepareEnvoiSAE->getLastError()
        );
        self::assertSame(self::STATUS_ABSENT_FROM_THE_ENUM, $this->currentStatusColumn($transactionId));
        self::assertSame([], $this->historyOf($transactionId));
    }

    public function testSendArchiveLogsAndWritesNothingForANullCurrentStatusAsBefore(): void
    {
        $transactionId = $this->insertTransaction(null);

        self::getContainer()->get(ActesArchiveControler::class)->sendArchive($transactionId);

        self::assertNull($this->currentStatusColumn($transactionId));
        self::assertSame([], $this->historyOf($transactionId));
    }

    public function testSendArchiveFailsOnACurrentStatusOutsideTheEnumWithTheTransactionAndTheValue(): void
    {
        $transactionId = $this->insertTransaction(self::STATUS_ABSENT_FROM_THE_ENUM);

        $this->expectException(UnknownActesStatusException::class);
        $this->expectExceptionMessage("Transaction Actes $transactionId : statut 99 inconnu (last_status_id)");

        self::getContainer()->get(ActesArchiveControler::class)->sendArchive($transactionId);
    }
}
