<?php

declare(strict_types=1);

namespace S2low\Tests\Services\Helios;

use Malkusch\Lock\Mutex\NullMutex;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Pheanstalk\Job;
use Pheanstalk\Pheanstalk;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use S2low\Enum\HeliosStatus;
use S2low\Services\Helios\HeliosAnalyseFichierAEnvoyerWorker;
use S2low\Services\Helios\HeliosEnvoiWorkerFactory;
use S2lowLegacy\Class\BeanstalkdWrapper;
use S2lowLegacy\Class\CustomizableWorkerRunner;
use S2lowLegacy\Class\IWorker;
use S2lowLegacy\Class\JobFetchingStrategy;
use S2lowLegacy\Class\RedisMutexWrapper;
use S2lowLegacy\Class\WorkerRunnerWithDataFromBeanstalkd;
use S2lowLegacy\Lib\SigTermHandler;
use S2lowTestCase;

final class HeliosWorkersUnknownStatusTest extends S2lowTestCase
{
    private const int POISONED_TRANSACTION_ID = 5000;
    private const int OTHER_TRANSACTION_ID = 5001;
    private const int STATUS_ABSENT_FROM_THE_ENUM = 12;
    private const string ANALYSIS_WORKER = 'analyse';
    private const string SENDING_WORKER = 'envoi';

    private TestHandler $logs;
    private Pheanstalk&MockObject $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logs = new TestHandler();
        self::getContainer()->set('logger', new Logger('worker', [$this->logs]));
        $this->queue = $this->createMock(Pheanstalk::class);
        $this->insertTransaction(self::POISONED_TRANSACTION_ID);
        $this->insertTransaction(self::OTHER_TRANSACTION_ID);
    }

    public static function workers(): array
    {
        return [
            'analyse des fichiers à envoyer' => [self::ANALYSIS_WORKER, HeliosStatus::POSTE],
            'envoi' => [self::SENDING_WORKER, HeliosStatus::EN_ATTENTE],
        ];
    }

    /** @dataProvider workers */
    public function testAHistoryStatusOutsideTheEnumSetsTheTransactionInErrorAndEndsTheBeanstalkdJob(string $workerName): void
    {
        $historyId = $this->insertHistory(self::POISONED_TRANSACTION_ID, self::STATUS_ABSENT_FROM_THE_ENUM);
        $this->queue->expects(self::once())->method('delete');
        $this->queue->expects(self::never())->method('release');

        $this->beanstalkdRunner($workerName, self::POISONED_TRANSACTION_ID)->work();

        $expectedMessage = sprintf(
            'Transaction Helios %d : statut %d inconnu (helios_transactions_workflow %d)',
            self::POISONED_TRANSACTION_ID,
            self::STATUS_ABSENT_FROM_THE_ENUM,
            $historyId
        );
        self::assertSame(
            [[self::STATUS_ABSENT_FROM_THE_ENUM, 'historique'], [HeliosStatus::ERREUR->value, $expectedMessage]],
            $this->history(self::POISONED_TRANSACTION_ID)
        );
        self::assertSame(HeliosStatus::ERREUR->value, $this->currentStatus(self::POISONED_TRANSACTION_ID));
        self::assertSame([$expectedMessage], $this->errorMessages());
    }

    /** @dataProvider workers */
    public function testAHistoryStatusOutsideTheEnumDoesNotStopTheLoopOfTheOtherRunner(string $workerName): void
    {
        $this->insertHistory(self::POISONED_TRANSACTION_ID, self::STATUS_ABSENT_FROM_THE_ENUM);
        $this->insertHistory(self::OTHER_TRANSACTION_ID, HeliosStatus::ACQUITTE->value);

        $hasRunSuccessfully = $this->customizableRunner(
            $workerName,
            [self::POISONED_TRANSACTION_ID, self::OTHER_TRANSACTION_ID]
        )->work();

        self::assertTrue($hasRunSuccessfully);
        self::assertSame(
            [self::POISONED_TRANSACTION_ID, self::OTHER_TRANSACTION_ID],
            $this->abandonedTransactions()
        );
        self::assertSame(HeliosStatus::ERREUR->value, $this->currentStatus(self::POISONED_TRANSACTION_ID));
    }

    /** @dataProvider workers */
    public function testAValidStatusThatIsNotTheExpectedOneIsAbandonedWithoutWriting(
        string $workerName,
        HeliosStatus $expectedStatus
    ): void {
        $unexpectedStatus = $expectedStatus === HeliosStatus::POSTE ? HeliosStatus::EN_ATTENTE : HeliosStatus::POSTE;
        $this->insertHistory(self::POISONED_TRANSACTION_ID, $unexpectedStatus->value);
        $this->queue->expects(self::once())->method('delete');
        $this->queue->expects(self::never())->method('release');

        $this->beanstalkdRunner($workerName, self::POISONED_TRANSACTION_ID)->work();

        self::assertSame([[$unexpectedStatus->value, 'historique']], $this->history(self::POISONED_TRANSACTION_ID));
        self::assertSame(HeliosStatus::ACQUITTE->value, $this->currentStatus(self::POISONED_TRANSACTION_ID));
        self::assertSame([self::POISONED_TRANSACTION_ID], $this->abandonedTransactions());
        self::assertSame([], $this->errorMessages());
    }

    private function beanstalkdRunner(string $workerName, int $transactionId): WorkerRunnerWithDataFromBeanstalkd
    {
        $job = $this->createMock(Job::class);
        $job->method('getData')->willReturn((string) $transactionId);
        $this->queue->method('reserve')->willReturnOnConsecutiveCalls($job, ...array_fill(0, 10, null));
        $this->queue->method('statsJob')->willReturn([]);
        $beanstalkd = $this->createMock(BeanstalkdWrapper::class);
        $beanstalkd->method('getQueue')->willReturn($this->queue);
        $mutexes = $this->createMock(RedisMutexWrapper::class);
        $mutexes->method('getMutex')->willReturn(new NullMutex());

        return new WorkerRunnerWithDataFromBeanstalkd(
            $this->worker($workerName),
            $beanstalkd,
            $this->runnerLogger(),
            $this->createMock(SigTermHandler::class),
            $mutexes
        );
    }

    private function customizableRunner(string $workerName, array $transactionIds): CustomizableWorkerRunner
    {
        $jobs = new class ($transactionIds) implements JobFetchingStrategy {
            public function __construct(private readonly array $transactionIds)
            {
            }

            public function init(IWorker $worker, LoggerInterface $s2lowLogger): void
            {
            }

            public function getAllData(IWorker $worker, LoggerInterface $s2lowLogger): iterable
            {
                return array_map(fn (int $id): string => (string) $id, $this->transactionIds);
            }
        };

        return new CustomizableWorkerRunner(
            $this->worker($workerName),
            $this->runnerLogger(),
            $this->createMock(SigTermHandler::class),
            0,
            $jobs
        );
    }

    private function worker(string $workerName): IWorker
    {
        if ($workerName === self::ANALYSIS_WORKER) {
            return self::getContainer()->get(HeliosAnalyseFichierAEnvoyerWorker::class);
        }
        return self::getContainer()->get(HeliosEnvoiWorkerFactory::class)->get(false);
    }

    private function runnerLogger(): LoggerInterface
    {
        return new Logger('runner', [$this->logs]);
    }

    private function errorMessages(): array
    {
        return array_map(
            fn ($record): string => $record->message,
            array_values(array_filter($this->logs->getRecords(), fn ($record): bool => $record->level->isHigherThan(Level::Warning)))
        );
    }

    private function abandonedTransactions(): array
    {
        $abandoned = array_filter(
            $this->logs->getRecords(),
            fn ($record): bool => $record->message === "Le travail n'est plus à faire, abandon"
        );
        return array_map(fn ($record): int => (int) $record->context[0], array_values($abandoned));
    }

    private function insertTransaction(int $transactionId): void
    {
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, last_status_id)'
            . " VALUES (?, 13, 1, 'pes.xml', ?)",
            $transactionId,
            HeliosStatus::ACQUITTE->value
        );
    }

    private function insertHistory(int $transactionId, int $statusId): int
    {
        return (int) $this->getSQLQuery()->queryOne(
            'INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message)'
            . " VALUES (?, ?, '2020-01-01 10:00:00+01', 'historique') RETURNING id",
            $transactionId,
            $statusId
        );
    }

    private function history(int $transactionId): array
    {
        $rows = $this->getSQLQuery()->query(
            'SELECT status_id, message FROM helios_transactions_workflow WHERE transaction_id = ? ORDER BY id',
            $transactionId
        );
        return array_map(fn (array $row): array => [(int) $row['status_id'], $row['message']], $rows);
    }

    private function currentStatus(int $transactionId): int
    {
        return (int) $this->getSQLQuery()->queryOne(
            'SELECT last_status_id FROM helios_transactions WHERE id = ?',
            $transactionId
        );
    }
}
