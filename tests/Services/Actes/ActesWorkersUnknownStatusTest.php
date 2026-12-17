<?php

declare(strict_types=1);

namespace S2low\Tests\Services\Actes;

use Malkusch\Lock\Mutex\NullMutex;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Pheanstalk\Job;
use Pheanstalk\Pheanstalk;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use S2low\Enum\ActesStatus;
use S2low\Tests\S2lowLegacy\Class\actes\Status\ActesStatusTestData;
use S2lowLegacy\Class\actes\ActesAnalyseFichierAEnvoyerWorker;
use S2lowLegacy\Class\actes\ActesEnvoiFichierWorker;
use S2lowLegacy\Class\BeanstalkdWrapper;
use S2lowLegacy\Class\CustomizableWorkerRunner;
use S2lowLegacy\Class\IWorker;
use S2lowLegacy\Class\JobFetchingStrategy;
use S2lowLegacy\Class\RedisMutexWrapper;
use S2lowLegacy\Class\WorkerRunnerWithDataFromBeanstalkd;
use S2lowLegacy\Lib\SigTermHandler;
use S2lowTestCase;

final class ActesWorkersUnknownStatusTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int STATUS_ABSENT_FROM_THE_ENUM = 99;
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
    }

    public static function workers(): array
    {
        return [
            'analyse des fichiers à envoyer' => [self::ANALYSIS_WORKER, ActesStatus::POSTE],
            'envoi des fichiers' => [self::SENDING_WORKER, ActesStatus::EN_ATTENTE_DE_TRANSMISSION],
        ];
    }

    /** @dataProvider workers */
    public function testACurrentStatusOutsideTheEnumSetsTheTransactionInErrorAndEndsTheBeanstalkdJob(string $workerName): void
    {
        $transactionId = $this->insertTransaction(self::STATUS_ABSENT_FROM_THE_ENUM);
        $this->queue->expects(self::once())->method('delete');
        $this->queue->expects(self::never())->method('release');

        $this->beanstalkdRunner($workerName, $this->envelopeOf($transactionId))->work();

        $expectedMessage = "Transaction Actes $transactionId : statut 99 inconnu (last_status_id)";
        self::assertSame([[ActesStatus::ERREUR->value, $expectedMessage]], $this->statusesAndMessagesOf($transactionId));
        self::assertSame(ActesStatus::ERREUR->value, $this->currentStatusColumn($transactionId));
        self::assertSame([$expectedMessage], $this->errorMessages());
    }

    public function testAnalysisOfACurrentStatusOutsideTheEnumDoesNotStopTheLoopOfTheOtherRunner(): void
    {
        $poisonedTransactionId = $this->insertTransaction(self::STATUS_ABSENT_FROM_THE_ENUM);
        $otherTransactionId = $this->insertTransaction(ActesStatus::TRANSMIS->value);
        $envelopeIds = [$this->envelopeOf($poisonedTransactionId), $this->envelopeOf($otherTransactionId)];

        $hasRunSuccessfully = $this->customizableRunner(self::ANALYSIS_WORKER, $envelopeIds)->work();

        self::assertTrue($hasRunSuccessfully);
        self::assertSame($envelopeIds, $this->abandonedEnvelopes());
        self::assertSame(ActesStatus::ERREUR->value, $this->currentStatusColumn($poisonedTransactionId));
    }

    public function testSendingOfACurrentStatusOutsideTheEnumDoesNotStopTheLoopOfTheOtherRunner(): void
    {
        $poisonedTransactionId = $this->insertTransaction(self::STATUS_ABSENT_FROM_THE_ENUM);
        $otherTransactionId = $this->insertTransaction(ActesStatus::TRANSMIS->value);

        $hasRunSuccessfully = $this->customizableRunner(
            self::SENDING_WORKER,
            [$this->envelopeOf($poisonedTransactionId), $this->envelopeOf($otherTransactionId)]
        )->work();

        self::assertTrue($hasRunSuccessfully);
        self::assertSame(
            [
                "Transaction Actes $poisonedTransactionId : statut 99 inconnu (last_status_id)",
                "La transaction $otherTransactionId à poster n'est pas en attente de transmission : état 3 trouvé",
            ],
            $this->errorMessages()
        );
        self::assertSame(ActesStatus::ERREUR->value, $this->currentStatusColumn($poisonedTransactionId));
    }

    public function testAnalysisAbandonsAValidStatusThatIsNotPosteWithoutWriting(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::TRANSMIS->value);
        $envelopeId = $this->envelopeOf($transactionId);
        $this->queue->expects(self::once())->method('delete');
        $this->queue->expects(self::never())->method('release');

        $this->beanstalkdRunner(self::ANALYSIS_WORKER, $envelopeId)->work();

        self::assertSame([], $this->historyOf($transactionId));
        self::assertSame(ActesStatus::TRANSMIS->value, $this->currentStatusColumn($transactionId));
        self::assertSame([$envelopeId], $this->abandonedEnvelopes());
        self::assertSame([], $this->errorMessages());
    }

    public function testAnalysisAbandonsANullCurrentStatusWithoutWriting(): void
    {
        $transactionId = $this->insertTransaction(null);
        $envelopeId = $this->envelopeOf($transactionId);
        $this->queue->expects(self::once())->method('delete');

        $this->beanstalkdRunner(self::ANALYSIS_WORKER, $envelopeId)->work();

        self::assertSame([], $this->historyOf($transactionId));
        self::assertNull($this->currentStatusColumn($transactionId));
        self::assertSame([$envelopeId], $this->abandonedEnvelopes());
        self::assertSame([], $this->errorMessages());
    }

    public function testSendingRefusesAValidStatusThatIsNotEnAttenteDeTransmissionWithoutWriting(): void
    {
        $transactionId = $this->insertTransaction(ActesStatus::POSTE->value);
        $this->queue->expects(self::once())->method('delete');
        $this->queue->expects(self::never())->method('release');

        $this->beanstalkdRunner(self::SENDING_WORKER, $this->envelopeOf($transactionId))->work();

        self::assertSame([], $this->historyOf($transactionId));
        self::assertSame(ActesStatus::POSTE->value, $this->currentStatusColumn($transactionId));
        self::assertSame(
            ["La transaction $transactionId à poster n'est pas en attente de transmission : état 1 trouvé"],
            $this->errorMessages()
        );
    }

    public function testSendingRefusesANullCurrentStatusWithoutWriting(): void
    {
        $transactionId = $this->insertTransaction(null);
        $this->queue->expects(self::once())->method('delete');

        $this->beanstalkdRunner(self::SENDING_WORKER, $this->envelopeOf($transactionId))->work();

        self::assertSame([], $this->historyOf($transactionId));
        self::assertNull($this->currentStatusColumn($transactionId));
        self::assertSame(
            ["La transaction $transactionId à poster n'est pas en attente de transmission : état  trouvé"],
            $this->errorMessages()
        );
    }

    private function beanstalkdRunner(string $workerName, int $envelopeId): WorkerRunnerWithDataFromBeanstalkd
    {
        $job = $this->createMock(Job::class);
        $job->method('getData')->willReturn((string) $envelopeId);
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

    private function customizableRunner(string $workerName, array $envelopeIds): CustomizableWorkerRunner
    {
        $jobs = new class ($envelopeIds) implements JobFetchingStrategy {
            public function __construct(private readonly array $envelopeIds)
            {
            }

            public function init(IWorker $worker, LoggerInterface $s2lowLogger): void
            {
            }

            public function getAllData(IWorker $worker, LoggerInterface $s2lowLogger): iterable
            {
                return array_map(fn (int $id): string => (string) $id, $this->envelopeIds);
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
            return self::getContainer()->get(ActesAnalyseFichierAEnvoyerWorker::class);
        }
        return self::getContainer()->get(ActesEnvoiFichierWorker::class);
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

    private function abandonedEnvelopes(): array
    {
        $abandoned = array_filter(
            $this->logs->getRecords(),
            fn ($record): bool => $record->message === "Le travail n'est plus à faire, abandon"
        );
        return array_map(fn ($record): int => (int) $record->context[0], array_values($abandoned));
    }

    private function envelopeOf(int $transactionId): int
    {
        return (int) $this->connection()->fetchOne('SELECT envelope_id FROM actes_transactions WHERE id = ?', [$transactionId]);
    }

    private function statusesAndMessagesOf(int $transactionId): array
    {
        return array_map(
            fn (array $entry): array => [$entry['status_id'], $entry['message']],
            $this->historyOf($transactionId)
        );
    }
}
