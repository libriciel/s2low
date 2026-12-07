<?php

use PHPUnit\ActesUtilitiesTestTrait;
use Psr\Log\LoggerInterface;
use S2low\Enum\PadesFailureReason;
use S2low\Exceptions\PadesFailureException;
use S2low\Services\Actes\Pades\PadesFailure;
use S2low\Services\Actes\Pades\SignatureIdentity;
use S2low\Services\PdfValidator;
use S2lowLegacy\Class\actes\ActesAnalyseFichierAEnvoyerWorker;
use S2lowLegacy\Class\actes\ActesScriptHelper;
use S2lowLegacy\Class\actes\ActesStatusSQL;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Class\actes\ActesTypePJSQL;
use S2lowLegacy\Class\actes\ActesUpdateClassificationSQL;
use S2lowLegacy\Class\actes\ArchiveValidatorFactory;
use S2lowLegacy\Class\PadesValid;
use S2lowLegacy\Class\RecoverableException;
use S2lowLegacy\Class\TmpFolder;
use S2lowLegacy\Class\WorkerScript;
use S2lowLegacy\Model\LogsSQL;

require_once __DIR__ . "/ActesCreator.php";

class ActesAnalyseFichierAEnvoyerWorkerTest extends S2lowTestCase
{
    use ActesUtilitiesTestTrait;

    private $tmpFolder;
    private $tmp_dir;

    public function testQueueName()
    {
        $this->assertEquals(
            ActesAnalyseFichierAEnvoyerWorker::QUEUE_NAME,
            $this->getActesAnalysFichierAEnvoyerWorker()->getQueueName()
        );
    }

    private function getActesAnalysFichierAEnvoyerWorker(
        $padesMock = null,
        ?PdfValidator $pdfValidator = null
    ): ActesAnalyseFichierAEnvoyerWorker {
        $padesValid = $padesMock ?? self::getContainer()->get(PadesValid::class);

        return new ActesAnalyseFichierAEnvoyerWorker(
            $this->s2lowLogger,
            self::getContainer()->get(ActesTransactionsSQL::class),
            self::getContainer()->getParameter('app.actes_appli_trigramme'),
            self::getContainer()->getParameter('app.actes_appli_quadrigramme'),
            self::getContainer()->get(ActesScriptHelper::class),
            $padesValid,
            self::getContainer()->get(WorkerScript::class),
            self::getContainer()->get(ActesTypePJSQL::class),
            $pdfValidator ?? self::getContainer()->get(PdfValidator::class),
            self::getContainer()->get(ArchiveValidatorFactory::class)
        );
    }

    public function testGetId()
    {
        $this->assertEquals(
            42,
            $this->getActesAnalysFichierAEnvoyerWorker()->getData(42)
        );
    }

    /**
     * @throws Exception
     */
    public function testGetList()
    {
        $data = $this->createOneTransaction(__DIR__ . "/../../fixtures/ok/SLO-EACT--214502494--20170717-5.tar.gz");
        $result = $this->getActesAnalysFichierAEnvoyerWorker()->getAllId();
        $this->assertEquals([$data['envelope_id']], $result);
    }

    /**
     * @param $archivepath
     * @param bool $is_marche_public
     * @return array
     * @throws Exception
     */
    private function createOneTransaction($archivepath, $is_marche_public = false)
    {
        $filePath = $this->createFilePath($archivepath, $this->tmp_dir);
        $lastEnveloppeId = $this->createEnveloppe($filePath);
        $transaction_id = $this->createTransactionWithTmpDir(
            ActesStatusSQL::STATUS_POSTE,
            $archivepath,
            $this->tmp_dir,
            $lastEnveloppeId,
        );
        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $actesTransactionsSQL->setAntivirusCheck($transaction_id);

        if ($is_marche_public) {
            $sql = "UPDATE actes_transactions SET nature_code=?,classification=? WHERE id=?";
            $this->getSQLQuery()->query($sql, "4", "1.1", $transaction_id);
        }

        return ['envelope_id' => $lastEnveloppeId, 'transaction_id' => $transaction_id];
    }

    /**
     * @throws Exception
     */
    public function testValidateAllOne()
    {
        $transaction_id = $this->validateAll($this->projectDir . "/test/PHPUnit/fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz");
        $actesTransactionsSQL = self::getContainer()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ATTENTE_DE_TRANSMISSION, $transaction_info['last_status_id']);
        $transaction_info = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ATTENTE_DE_TRANSMISSION, $transaction_info['status_id']);
        $this->assertEquals(
            "Accepté par le TdT : validation OK",
            $transaction_info['message']
        );
        $logsSQL = self::getContainer()->get(LogsSQL::class);
        $liste = $logsSQL->getLastLog();
        $this->assertMatchesRegularExpression("#Transaction.*[0-9]* : passage à l'état en attente#", $liste['message']);
    }

    /**
     * @param $archivepath
     * @return array|bool|mixed
     * @throws Exception
     */
    private function validateAll($archivepath, $is_marche_public = false, $padesMock = null)
    {
        $data = $this->createOneTransaction($archivepath, $is_marche_public);
        $this->getActesAnalysFichierAEnvoyerWorker($padesMock)->work($data['envelope_id']);
        return $data['transaction_id'];
    }

    /**
     * @throws Exception
     */
    public function testValidateAllOneWithTypologieKO()
    {
        $this->getObjectInstancier()->get(ActesUpdateClassificationSQL::class)->insertActeNature(
            4,
            'CC',
            'Contrat et convention'
        );
        $this->getObjectInstancier()->get(ActesUpdateClassificationSQL::class)->insertActeTypePJ(4, '99_AU', 'test');

        $transaction_id = $this->validateAll(__DIR__ . "/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz");

        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['last_status_id']);
        $transaction_info = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['status_id']);
        $this->assertEquals(
            "Enveloppe invalide : La typologie 10_DE n'est pas permise sur le fichier 10_DE-002-000000000-20181001-201810241655-CC-1-1_1.pdf",
            $transaction_info['message']
        );
        $logsSQL = $this->getObjectInstancier()->get(LogsSQL::class);
        $liste = $logsSQL->getLastLog();
        $this->assertMatchesRegularExpression("#Transaction.*[0-9]* : passage à l'état erreur#", $liste['message']);
    }


    /**
     * @throws Exception
     */
    public function testValidateAllOneWithTyplogieOK()
    {
        $this->getObjectInstancier()->get(ActesUpdateClassificationSQL::class)->insertActeNature(
            4,
            'CC',
            'Contrat et convention'
        );
        $this->getObjectInstancier()->get(ActesUpdateClassificationSQL::class)->insertActeTypePJ(4, '99_CO', 'test');
        $this->getObjectInstancier()->get(ActesUpdateClassificationSQL::class)->insertActeTypePJ(4, '10_DE', 'test');

        $transaction_id = $this->validateAll(__DIR__ . "/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz");
        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ATTENTE_DE_TRANSMISSION, $transaction_info['last_status_id']);
        $transaction_info = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ATTENTE_DE_TRANSMISSION, $transaction_info['status_id']);
        $this->assertEquals(
            "Accepté par le TdT : validation OK",
            $transaction_info['message']
        );
        $logsSQL = $this->getObjectInstancier()->get(LogsSQL::class);
        $liste = $logsSQL->getLastLog();
        $this->assertMatchesRegularExpression("#Transaction.*[0-9]* : passage à l'état en attente#", $liste['message']);
    }


    /**
     * @throws Exception
     */
    public function testValidateAllOneBad()
    {
        $transaction_id = $this->validateAll(__DIR__ . "/../../fixtures/bad/SLO-EACT--214502494--20170717-5.tar.gz");
        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['last_status_id']);
        $transaction_info = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['status_id']);
        $this->assertEquals(
            "Enveloppe invalide : Le format text/plain du fichier 045-214502494-20170717-D201717-DE-1-1_1.txt n'est pas autorisé",
            $transaction_info['message']
        );
        $logsSQL = $this->getObjectInstancier()->get(LogsSQL::class);
        $liste = $logsSQL->getLastLog();
        $this->assertMatchesRegularExpression("#Transaction.*[0-9]* : passage à l'état erreur#", $liste['message']);
    }

    /**
     * @throws Exception
     */
    public function testValidateEmptyFile()
    {
        $data = $this->createOneTransaction(null);

        try {
            $this->getActesAnalysFichierAEnvoyerWorker()->work($data['envelope_id']);
        } catch (Exception $e) {
            $this->assertEquals(get_class($e), RecoverableException::class);
        }

        $transaction_id = $data["transaction_id"];
        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_POSTE, $transaction_info['last_status_id']);
        $transaction_info = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_POSTE, $transaction_info['status_id']);
    }

    /**
     * @throws Exception
     */
    public function testValidateAllOnePadesFailedRecoverable()
    {
        $padesMock = $this->getMockBuilder(PadesValid::class)->disableOriginalConstructor()->getMock();
        $padesMock->method("validate")->willThrowException(new RecoverableException("erreur de test"));

        $this->expectException(RecoverableException::class);
        $this->expectExceptionMessage("erreur de test");
        $transaction_id = $this->validateAll(
            __DIR__ . "/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz",
            padesMock: $padesMock
        );

        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_POSTE, $transaction_info['last_status_id']);
        $transaction_info = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_POSTE, $transaction_info['status_id']);
    }

    /**
     * @throws Exception
     */
    public function testValidateAllOnePadesFailedNotRecoverable()
    {
        $padesMock = $this->getMockBuilder(PadesValid::class)->disableOriginalConstructor()->getMock();
        $padesMock->method("validate")->willThrowException(new Exception("erreur de test"));

        $transaction_id = $this->validateAll(__DIR__ . "/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz", padesMock: $padesMock);

        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['last_status_id']);
        $transaction_info = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['status_id']);
        $this->assertSame(
            "Enveloppe invalide : 2 PDF sur 2 en erreur\n"
            . "- 10_DE-002-000000000-20181001-201810241655-CC-1-1_1.pdf : erreur de test\n"
            . "- 99_CO-002-000000000-20181001-201810241655-CC-1-1_2.pdf : erreur de test",
            $transaction_info['message']
        );
        $logsSQL = $this->getObjectInstancier()->get(LogsSQL::class);
        $liste = $logsSQL->getLastLog();
        $this->assertMatchesRegularExpression("#Transaction.*[0-9]* : passage à l'état erreur#", $liste['message']);
    }

    public function testReportsOnlyTheInvalidFilesWhenOthersAreValid(): void
    {
        $padesMock = $this->getMockBuilder(PadesValid::class)->disableOriginalConstructor()->getMock();
        $padesMock->method('validate')->willReturnCallback(
            static function (string $filepath): bool {
                if (str_starts_with(basename($filepath), '99_CO')) {
                    throw new Exception('signature invalide');
                }
                return true;
            }
        );

        $transaction_id = $this->validateAll(
            __DIR__ . '/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz',
            padesMock: $padesMock
        );

        $transaction_info = $this->getActesTransactionsSQL()->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertSame(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['status_id']);
        $this->assertSame(
            "Enveloppe invalide : 1 PDF sur 2 en erreur\n"
            . "- 99_CO-002-000000000-20181001-201810241655-CC-1-1_2.pdf : signature invalide",
            $transaction_info['message']
        );
    }

    public function testNamesTheInvalidFileByItsPostedFilenameWithTheFailingSignature(): void
    {
        $padesMock = $this->getMockBuilder(PadesValid::class)->disableOriginalConstructor()->getMock();
        $padesMock->method('validate')->willReturnCallback(
            static function (string $filepath): bool {
                if (str_starts_with(basename($filepath), '99_CO')) {
                    throw new PadesFailureException([
                        new PadesFailure(
                            PadesFailureReason::DocumentModified,
                            'Signed content does not match signature',
                            new SignatureIdentity(
                                'LOPES_Celine',
                                new DateTimeImmutable('2017-08-09 10:50', new DateTimeZone('Europe/Paris'))
                            )
                        ),
                    ]);
                }
                return true;
            }
        );
        $data = $this->createOneTransaction(__DIR__ . '/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz');
        $this->addIncludedFile(
            $data,
            '99_CO-002-000000000-20181001-201810241655-CC-1-1_2.pdf',
            'convention signée.pdf'
        );

        $this->getActesAnalysFichierAEnvoyerWorker($padesMock)->work($data['envelope_id']);

        $transaction_info = $this->getActesTransactionsSQL()->getLastTransactionWorkflowInfo($data['transaction_id']);
        $this->assertSame(
            "Enveloppe invalide : 1 PDF sur 2 en erreur\n"
            . "- convention signée.pdf : document modifié après sa signature (signature de LOPES_Celine du 09/08/2017)",
            $transaction_info['message']
        );
    }

    public function testKeepsTheWholeMessageWhenItIsLongerThan512Characters(): void
    {
        $technicalReason = trim(str_repeat('raison technique non reconnue ', 10));
        $padesMock = $this->getMockBuilder(PadesValid::class)->disableOriginalConstructor()->getMock();
        $padesMock->method('validate')->willThrowException(
            new PadesFailureException([new PadesFailure(PadesFailureReason::Unknown, $technicalReason)])
        );

        $transaction_id = $this->validateAll(
            __DIR__ . '/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz',
            padesMock: $padesMock
        );

        $message = $this->getActesTransactionsSQL()->getLastTransactionWorkflowInfo($transaction_id)['message'];
        $this->assertGreaterThan(512, mb_strlen($message));
        $this->assertSame(
            "Enveloppe invalide : 2 PDF sur 2 en erreur\n"
            . "- 10_DE-002-000000000-20181001-201810241655-CC-1-1_1.pdf : $technicalReason\n"
            . "- 99_CO-002-000000000-20181001-201810241655-CC-1-1_2.pdf : $technicalReason",
            $message
        );
    }

    public function testReportsACorruptedPdf(): void
    {
        $pdfValidator = $this->createMock(PdfValidator::class);
        $pdfValidator->method('check')->willThrowException(new UnexpectedValueException('Fichier pdf corrompu'));
        $data = $this->createOneTransaction(__DIR__ . '/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz');

        $this->getActesAnalysFichierAEnvoyerWorker(pdfValidator: $pdfValidator)->work($data['envelope_id']);

        $transaction_info = $this->getActesTransactionsSQL()->getLastTransactionWorkflowInfo($data['transaction_id']);
        $this->assertSame(
            "Enveloppe invalide : 2 PDF sur 2 en erreur\n"
            . "- 10_DE-002-000000000-20181001-201810241655-CC-1-1_1.pdf : PDF illisible ou corrompu\n"
            . "- 99_CO-002-000000000-20181001-201810241655-CC-1-1_2.pdf : PDF illisible ou corrompu",
            $transaction_info['message']
        );
    }

    private function addIncludedFile(array $transaction, string $filename, string $postedFilename): void
    {
        $sql = 'INSERT INTO actes_included_files (envelope_id, transaction_id, filename, posted_filename, filetype)'
            . ' VALUES (?, ?, ?, ?, ?)';
        $this->getSQLQuery()->query(
            $sql,
            $transaction['envelope_id'],
            $transaction['transaction_id'],
            $filename,
            $postedFilename,
            'application/pdf'
        );
    }

    public function testKeepsTransactionPostedWhenPadesValidFailsAfterAnInvalidFile(): void
    {
        $padesMock = $this->getMockBuilder(PadesValid::class)->disableOriginalConstructor()->getMock();
        $padesMock->method('validate')->willReturnOnConsecutiveCalls(
            $this->throwException(new Exception('signature invalide')),
            $this->throwException(new RecoverableException('pades-valid injoignable'))
        );
        $data = $this->createOneTransaction(__DIR__ . '/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz');

        try {
            $this->getActesAnalysFichierAEnvoyerWorker($padesMock)->work($data['envelope_id']);
            $this->fail('Une RecoverableException était attendue');
        } catch (RecoverableException $e) {
            $this->assertSame('pades-valid injoignable', $e->getMessage());
        }

        $transaction_info = $this->getActesTransactionsSQL()->getInfo($data['transaction_id']);
        $this->assertSame(ActesStatusSQL::STATUS_POSTE, $transaction_info['last_status_id']);
    }

    /**
     * @throws Exception
     */
    public function testValidateAllOneNoChekingCertificate()
    {
        $logsSQL = $this->getObjectInstancier()->get(LogsSQL::class);
        $transaction_id = $this->validateAll(
            __DIR__ . "/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz",
            true
        );
        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);

        $this->assertEquals(ActesStatusSQL::STATUS_EN_ATTENTE_DE_TRANSMISSION, $transaction_info['last_status_id']);
        $transaction_info = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ATTENTE_DE_TRANSMISSION, $transaction_info['status_id']);
        $this->assertEquals(
            "Accepté par le TdT : validation OK",
            $transaction_info['message']
        );

        $liste = $logsSQL->getLastLog();
        $this->assertMatchesRegularExpression("#Transaction.*[0-9]* : passage à l'état en attente#", $liste['message']);
    }

    /**
     * @throws Exception
     */
    public function testValidateAllNoChekingCertificateGlobale()
    {
        $transaction_id = $this->validateAll(__DIR__ . "/../../fixtures/ok/abc-TACT--000000000--20181024-4.tar.gz");
        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ATTENTE_DE_TRANSMISSION, $transaction_info['last_status_id']);
    }

    /**
     * @throws Exception
     */
    public function testValidateAllOneWithTypologieKOTypologieChecked()
    {
        $actesUpdateClassificationSQL = $this->getObjectInstancier()->get(ActesUpdateClassificationSQL::class);

        $actesUpdateClassificationSQL->updateClassification(
            "123456789",
            file_get_contents(__DIR__ . "/../../class/actes/fixtures/classification-exemple.xml")
        );

        $transaction_id = $this->validateAll(__DIR__ . "/../../fixtures/bad/abc-TACT--000000000--20181024-4.tar.gz");

        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['last_status_id']);
        $transaction_info = $actesTransactionsSQL->getLastTransactionWorkflowInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['status_id']);
        $this->assertEquals(
            "Enveloppe invalide : La typologie 99_AU n'est pas permise sur le fichier 99_AU-002-000000000-20181001-201810241655-CC-1-1_2.pdf pour la nature 4",
            $transaction_info['message']
        );
        $logsSQL = $this->getObjectInstancier()->get(LogsSQL::class);
        $liste = $logsSQL->getLastLog();
        $this->assertMatchesRegularExpression("#Transaction.*[0-9]* : passage à l'état erreur#", $liste['message']);
    }

    /**
     * @throws Exception
     */
    public function testValidateAllOneWithTypologieOKTypologieNotChecked()
    {
        $actesUpdateClassificationSQL = $this->getObjectInstancier()->get(ActesUpdateClassificationSQL::class);

        $actesUpdateClassificationSQL->updateClassification(
            "123456789",
            file_get_contents(__DIR__ . "/../../class/actes/fixtures/classification-exemple.xml")
        );

        $transaction_id = $this->validateAll(__DIR__ . "/../../fixtures/bad/abc-TACT--000000000--20181024-5.tar.gz");

        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($transaction_id);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ATTENTE_DE_TRANSMISSION, $transaction_info['last_status_id']);
    }

    public function testErrorIsHandled()
    {
        $archiveValidator = $this->getMockBuilder(
            \Libriciel\LibActes\ArchiveValidator::class
        )->disableOriginalConstructor()->getMock();
        $archiveValidator->method('validate')->willThrowException(new Error('oupsie'));

        $archiveValidatorFactory = $this->getMockBuilder(ArchiveValidatorFactory::class)
            ->disableOriginalConstructor()->getMock();

        $archiveValidatorFactory->method('get')->willReturn($archiveValidator);

        $worker = new ActesAnalyseFichierAEnvoyerWorker(
            $this->getObjectInstancier()->get(LoggerInterface::class),
            $this->getObjectInstancier()->get(ActesTransactionsSQL::class),
            $this->getObjectInstancier()->getParameter('app.actes_appli_trigramme'),
            $this->getObjectInstancier()->getParameter('app.actes_appli_quadrigramme'),
            $this->getObjectInstancier()->get(ActesScriptHelper::class),
            $this->getObjectInstancier()->get(PadesValid::class),
            $this->getObjectInstancier()->get(WorkerScript::class),
            $this->getObjectInstancier()->get(ActesTypePJSQL::class),
            $this->getObjectInstancier()->get(PdfValidator::class),
            $archiveValidatorFactory
        );

        $data = $this->createOneTransaction(__DIR__ . "/../../fixtures/ok/SLO-EACT--214502494--20170717-5.tar.gz");

        $worker->work($data['envelope_id']);
        $actesTransactionsSQL = self::getContainer()->get(ActesTransactionsSQL::class);
        $transaction_info = $actesTransactionsSQL->getInfo($data['transaction_id']);
        $this->assertEquals(ActesStatusSQL::STATUS_EN_ERREUR, $transaction_info['last_status_id']);
        $statusInfo = $actesTransactionsSQL->getLastTransactionWorkflowInfo($data['transaction_id']);
        $this->assertEquals("Enveloppe invalide : oupsie", $statusInfo['message']);
    }

    /**
     * @throws Exception
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpFolder = new TmpFolder();
        $this->tmp_dir = $this->tmpFolder->create();

        $padesValid = $this->getMockBuilder(PadesValid::class)->disableOriginalConstructor()->getMock();
        $padesValid->method("validate")->willReturn(true);

        $this->getObjectInstancier()->set(PadesValid::class, $padesValid);
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $this->tmpFolder->delete($this->tmp_dir);
    }

    protected function getActesTransactionsSQL(): ActesTransactionsSQL
    {
        return self::getContainer()->get(ActesTransactionsSQL::class);
    }
}
