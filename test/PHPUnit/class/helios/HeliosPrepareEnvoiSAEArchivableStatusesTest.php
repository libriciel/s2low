<?php

declare(strict_types=1);

use Psr\Log\LoggerInterface;
use S2lowLegacy\Class\helios\HeliosPrepareEnvoiSAE;

final class HeliosPrepareEnvoiSAEArchivableStatusesTest extends S2lowTestCase
{
    use PastellConfigurationTestTrait;

    private const int AUTHOR_USER_ID = 13;
    private const int FIRST_TRANSACTION_ID = 4800;
    private const int EN_ATTENTE_TRANSMISSION_SAE = 19;
    private const int STATUS_ABSENT_FROM_THE_ENUM = 12;
    private const string NOT_ARCHIVABLE_ERROR =
        "Impossible d'archiver une transaction qui n'est pas en état « Information disponible », « acquitté » ou « refusé ».";

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePastell();
        self::getContainer()->set(LoggerInterface::class, $this->logger);
    }

    public function testOnlyTheColumnValues4And6And8And11And20CanBePutWaitingForTheSae(): void
    {
        $accepted = [];
        foreach (range(-1, 24) as $offset => $status) {
            $transactionId = self::FIRST_TRANSACTION_ID + $offset;
            $this->insertTransaction($transactionId, $status);
            if ($this->prepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(self::AUTHOR_USER_ID, $transactionId)) {
                $accepted[] = $status;
            }
        }

        self::assertSame([4, 6, 8, 11, 20], $accepted);
    }

    public function testAnAcceptedTransactionIsWrittenWaitingForTheSae(): void
    {
        $this->insertTransaction(self::FIRST_TRANSACTION_ID, 6);

        $this->prepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(self::AUTHOR_USER_ID, self::FIRST_TRANSACTION_ID);

        self::assertSame(
            self::EN_ATTENTE_TRANSMISSION_SAE,
            $this->getSQLQuery()->queryOne('SELECT last_status_id FROM helios_transactions WHERE id = ?', self::FIRST_TRANSACTION_ID)
        );
        self::assertSame(
            [['status_id' => self::EN_ATTENTE_TRANSMISSION_SAE, 'message' => "En attente de l'envoi au SAE"]],
            $this->getSQLQuery()->query(
                'SELECT status_id, message FROM helios_transactions_workflow WHERE transaction_id = ? ORDER BY id',
                self::FIRST_TRANSACTION_ID
            )
        );
    }

    public function testARefusedTransactionIsLeftUntouchedWithAnExplicitError(): void
    {
        $this->insertTransaction(self::FIRST_TRANSACTION_ID, 3);
        $prepareEnvoiSAE = $this->prepareEnvoiSAE();

        $accepted = $prepareEnvoiSAE->setArchiveEnAttenteEnvoiSEA(self::AUTHOR_USER_ID, self::FIRST_TRANSACTION_ID);

        self::assertFalse($accepted);
        self::assertSame(
            "Impossible d'archiver une transaction qui n'est pas en état « Information disponible », « acquitté » ou « refusé ».",
            $prepareEnvoiSAE->getLastError()
        );
        self::assertSame(3, $this->getSQLQuery()->queryOne('SELECT last_status_id FROM helios_transactions WHERE id = ?', self::FIRST_TRANSACTION_ID));
    }

    public function testTheArchivableCheckReadsTheColumnAndNotTheHistory(): void
    {
        $this->insertTransaction(self::FIRST_TRANSACTION_ID, 4);
        $this->getSQLQuery()->query(
            "INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, 3, '2020-01-02 10:00:00+01', 'Transmis')",
            self::FIRST_TRANSACTION_ID
        );

        self::assertTrue($this->prepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(self::AUTHOR_USER_ID, self::FIRST_TRANSACTION_ID));
    }

    public function testATransactionWithoutCurrentStatusIsRefusedAsNotArchivable(): void
    {
        $this->insertTransaction(self::FIRST_TRANSACTION_ID, null);
        $prepareEnvoiSAE = $this->prepareEnvoiSAE();

        $accepted = $prepareEnvoiSAE->setArchiveEnAttenteEnvoiSEA(self::AUTHOR_USER_ID, self::FIRST_TRANSACTION_ID);

        self::assertFalse($accepted);
        self::assertSame(self::NOT_ARCHIVABLE_ERROR, $prepareEnvoiSAE->getLastError());
    }

    public function testACurrentStatusOutsideTheEnumIsRefusedWithTheTransactionAndTheValue(): void
    {
        $this->insertTransaction(self::FIRST_TRANSACTION_ID, self::STATUS_ABSENT_FROM_THE_ENUM);
        $prepareEnvoiSAE = $this->prepareEnvoiSAE();

        $accepted = $prepareEnvoiSAE->setArchiveEnAttenteEnvoiSEA(self::AUTHOR_USER_ID, self::FIRST_TRANSACTION_ID);

        self::assertFalse($accepted);
        self::assertSame(
            'Transaction Helios ' . self::FIRST_TRANSACTION_ID . ' : statut 12 inconnu (last_status_id)',
            $prepareEnvoiSAE->getLastError()
        );
    }

    private function prepareEnvoiSAE(): HeliosPrepareEnvoiSAE
    {
        return self::getContainer()->get(HeliosPrepareEnvoiSAE::class);
    }

    private function insertTransaction(int $id, ?int $lastStatus): void
    {
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id)'
            . " VALUES (?, ?, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 10:00:00+01', ?)",
            $id,
            self::AUTHOR_USER_ID,
            $lastStatus
        );
    }
}
