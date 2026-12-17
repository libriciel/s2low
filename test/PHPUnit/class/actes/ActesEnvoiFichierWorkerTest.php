<?php

declare(strict_types=1);

namespace PHPUnit\class\actes;

use Exception;
use Monolog\Level;
use PHPUnit\Framework\MockObject\MockObject;
use S2low\Repository\ActesTransactionRepository;
use S2low\Services\Actes\ActesUnknownStatusErrorRecorder;
use S2lowLegacy\Class\actes\ActesEnvelopeSQL;
use S2lowLegacy\Class\actes\ActesEnvoiFichierWorker;
use S2lowLegacy\Class\actes\ActesFileSender;
use S2lowLegacy\Class\actes\ActesScriptHelper;
use S2low\Enum\ActesStatus;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Class\actes\ActesTransmissionWindowsSQL;
use S2lowLegacy\Class\RecoverableException;
use S2lowLegacy\Class\TmpFolder;
use S2lowLegacy\Model\LogsSQL;
use S2lowTestCase;

class ActesEnvoiFichierWorkerTest extends S2lowTestCase
{
    private string $enveloppe_directory;
    private string $siren;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siren = '491011698';
        $this->enveloppe_directory = $this->tmpPathFolder . '/' . $this->siren;
        mkdir($this->enveloppe_directory);

        $actesFileSender = $this->getMockBuilder(ActesFileSender::class)->disableOriginalConstructor()->getMock();
        self::getContainer()->set(ActesFileSender::class, $actesFileSender);
    }

    public function tearDown(): void
    {
        (new TmpFolder())->delete($this->enveloppe_directory);
        parent::tearDown();
    }


    /**
     * @throws RecoverableException
     */
    public function testEnvoiUneEnveloppe()
    {
        $transaction_id = $this->createTransaction(
            ActesStatus::EN_ATTENTE_DE_TRANSMISSION->value,
            __DIR__ . '/../../fixtures/ok/SLO-EACT--214502494--20170717-5.tar.gz'
        );
        $actesTransactionsSQL = self::getContainer()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);

        /** @var ActesEnvoiFichierWorker $actesEnvoiFichierController */
        $actesEnvoiFichierController = self::getContainer()->get(ActesEnvoiFichierWorker::class);
        $actesEnvoiFichierController->work($transaction_info['envelope_id']);

        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        static::assertSame(ActesStatus::TRANSMIS->value, $transaction_info['last_status_id']);
        $lastTransactionWorkflowInfo = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        static::assertSame(ActesStatus::TRANSMIS->value, $lastTransactionWorkflowInfo['status_id']);
        static::assertSame(
            'Transmis au MI',
            $lastTransactionWorkflowInfo['message']
        );
        $logsSQL = self::getContainer()->get(LogsSQL::class);
        $liste = $logsSQL->getLastLog();
        static::assertMatchesRegularExpression("#Transaction.*[0-9]* : passage à l'état transmis#", $liste['message']);
    }

    /**
     * @return void
     */
    public function testEnvoiUneEnveloppeMauvaisEtat()
    {
        $transaction_id = $this->createTransaction(
            ActesStatus::TRANSMIS->value,
            __DIR__ . '/../../fixtures/ok/SLO-EACT--214502494--20170717-5.tar.gz'
        );

        $actesTransactionsSQL = self::getContainer()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);

        $envelope_id = $transaction_info['envelope_id'];

        $actesEnvoiFichierWorker = $this->getActesEnvoiFichierWorker();

        $actesEnvoiFichierWorker->work($envelope_id);


        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        static::assertSame(ActesStatus::TRANSMIS->value, $transaction_info['last_status_id']);
        $lastTransactionWorkflowInfo = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        static::assertSame(ActesStatus::TRANSMIS->value, $lastTransactionWorkflowInfo['status_id']);
        static::assertSame(
            'Creation',
            $lastTransactionWorkflowInfo['message']
        );

        self::assertTrue(
            $this->testHandler->hasRecord(
                "La transaction $transaction_id à poster n'est pas en attente de transmission : état 3 trouvé",
                Level::Error
            )
        );
    }

    public function testEnvoiUneEnveloppeFailed()
    {
        $transaction_id = $this->createTransaction(
            ActesStatus::EN_ATTENTE_DE_TRANSMISSION->value,
            __DIR__ . '/../../fixtures/ok/SLO-EACT--214502494--20170717-5.tar.gz'
        );
        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);

        /** @var MockObject|ActesFileSender $actesFileSender */
        $actesFileSender = $this->getObjectInstancier()->get(ActesFileSender::class);

        $actesFileSender->method('send')->willThrowException(new Exception('Erreur du mock'));

        self::expectException(Exception::class);
        self::expectExceptionMessage('Erreur du mock');
        /** @var ActesEnvoiFichierWorker $actesEnvoiFichierWorker */
        $actesEnvoiFichierWorker = $this->getObjectInstancier()->get(ActesEnvoiFichierWorker::class);
        $actesEnvoiFichierWorker->work($transaction_info['envelope_id']);

        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        static::assertSame(ActesStatus::EN_ATTENTE_DE_TRANSMISSION->value, $transaction_info['last_status_id']);

        self::assertTrue(
            $this->testHandler->hasRecordThatMatches(
                '#Erreur du mock#',
                Level::Error
            )
        );
    }

    private function createTransaction($status, $archive_path)
    {
        $archive_name = basename($archive_path);

        copy($archive_path, $this->enveloppe_directory . "/$archive_name");

        $sql = 'INSERT INTO actes_envelopes(user_id,file_path) VALUES(1,?) returning ID';
        $envelope_id = $this->getSQLQuery()->queryOne($sql, $this->siren . "/$archive_name");


        $sql = 'INSERT INTO actes_transactions(envelope_id,last_status_id,user_id,authority_id,antivirus_check) VALUES (?,?,?,?,?) returning ID;';
        $transaction_id = $this->getSQLQuery()->queryOne($sql, $envelope_id, $status, 1, 1, true);

        $sql = 'INSERT INTO actes_transactions_workflow(transaction_id, status_id, date, message, flux_retour) VALUES (?,?,now(),?,?)';
        $this->getSQLQuery()->queryOne($sql, $transaction_id, $status, 'Creation', '');
        return $transaction_id;
    }

    private function getActesEnvoiFichierWorker(): ActesEnvoiFichierWorker
    {
        return new ActesEnvoiFichierWorker(
            $this->s2lowLogger,
            self::getContainer()->get(ActesTransactionsSQL::class),
            self::getContainer()->get(ActesEnvelopeSQL::class),
            self::getContainer()->get(ActesScriptHelper::class),
            self::getContainer()->get(ActesTransmissionWindowsSQL::class),
            self::getContainer()->get(ActesFileSender::class),
            self::getContainer()->getParameter('app.actes_ministere_acronyme'),
            self::getContainer()->get('app.localFileResolver.acte_enveloppe'),
            self::getContainer()->get(ActesTransactionRepository::class),
            self::getContainer()->get(ActesUnknownStatusErrorRecorder::class),
        );
    }
}
