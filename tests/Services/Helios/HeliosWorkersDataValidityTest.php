<?php

declare(strict_types=1);

namespace S2low\Tests\Services\Helios;

use S2low\Enum\HeliosStatus;
use S2low\Services\Helios\HeliosAnalyseFichierAEnvoyerWorker;
use S2low\Services\Helios\HeliosEnvoiWorkerFactory;
use S2lowLegacy\Class\IWorker;
use S2lowTestCase;

final class HeliosWorkersDataValidityTest extends S2lowTestCase
{
    private const int TRANSACTION_ID = 5000;
    private const int STATUS_ABSENT_FROM_THE_ENUM = 12;
    private const string LATEST_DATE = '2020-01-02 10:00:00+01';
    private const string EARLIER_DATE = '2020-01-01 10:00:00+01';

    protected function setUp(): void
    {
        parent::setUp();
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, last_status_id)'
            . " VALUES (?, 13, 1, 'pes.xml', ?)",
            self::TRANSACTION_ID,
            HeliosStatus::ACQUITTE->value
        );
    }

    public function testTheAnalysisWorkerAcceptsATransactionWhoseLatestHistoryIsPosted(): void
    {
        $this->insertHistory(HeliosStatus::POSTE->value, self::LATEST_DATE);
        $this->insertHistory(HeliosStatus::EN_ATTENTE->value, self::EARLIER_DATE);

        self::assertTrue($this->analysisWorker()->isDataValid((string) self::TRANSACTION_ID));
    }

    public function testTheAnalysisWorkerRefusesATransactionWhoseLatestHistoryIsNotPosted(): void
    {
        $this->insertHistory(HeliosStatus::EN_ATTENTE->value, self::LATEST_DATE);
        $this->insertHistory(HeliosStatus::POSTE->value, self::EARLIER_DATE);

        self::assertFalse($this->analysisWorker()->isDataValid((string) self::TRANSACTION_ID));
    }

    public function testTheSendingWorkerAcceptsATransactionWhoseLatestHistoryIsWaiting(): void
    {
        $this->insertHistory(HeliosStatus::EN_ATTENTE->value, self::LATEST_DATE);

        self::assertTrue($this->sendingWorker()->isDataValid((string) self::TRANSACTION_ID));
    }

    public function testTheSendingWorkerRefusesATransactionWhoseLatestHistoryIsNotWaiting(): void
    {
        $this->insertHistory(HeliosStatus::POSTE->value, self::LATEST_DATE);

        self::assertFalse($this->sendingWorker()->isDataValid((string) self::TRANSACTION_ID));
    }

    public function testBothWorkersRefuseATransactionWithoutHistory(): void
    {
        self::assertSame(
            [false, false],
            [
                $this->analysisWorker()->isDataValid((string) self::TRANSACTION_ID),
                $this->sendingWorker()->isDataValid((string) self::TRANSACTION_ID),
            ]
        );
    }

    public function testTheAnalysisWorkerRefusesAndSetsInErrorATransactionWithAHistoryStatusOutsideTheEnum(): void
    {
        $this->insertHistory(self::STATUS_ABSENT_FROM_THE_ENUM, self::LATEST_DATE);

        $isDataValid = $this->analysisWorker()->isDataValid((string) self::TRANSACTION_ID);

        self::assertFalse($isDataValid);
        self::assertSame(HeliosStatus::ERREUR->value, $this->currentStatus());
    }

    public function testTheSendingWorkerRefusesAndSetsInErrorATransactionWithAHistoryStatusOutsideTheEnum(): void
    {
        $this->insertHistory(self::STATUS_ABSENT_FROM_THE_ENUM, self::LATEST_DATE);

        $isDataValid = $this->sendingWorker()->isDataValid((string) self::TRANSACTION_ID);

        self::assertFalse($isDataValid);
        self::assertSame(HeliosStatus::ERREUR->value, $this->currentStatus());
    }

    private function analysisWorker(): IWorker
    {
        return self::getContainer()->get(HeliosAnalyseFichierAEnvoyerWorker::class);
    }

    private function sendingWorker(): IWorker
    {
        return self::getContainer()->get(HeliosEnvoiWorkerFactory::class)->get(false);
    }

    private function currentStatus(): int
    {
        return (int) $this->getSQLQuery()->queryOne(
            'SELECT last_status_id FROM helios_transactions WHERE id = ?',
            self::TRANSACTION_ID
        );
    }

    private function insertHistory(int $status, string $date): void
    {
        $this->getSQLQuery()->query(
            "INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, ?, 'historique')",
            self::TRANSACTION_ID,
            $status,
            $date
        );
    }
}
