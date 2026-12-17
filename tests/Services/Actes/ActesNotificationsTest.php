<?php

use Monolog\Handler\TestHandler;
use Monolog\Level;
use S2low\Services\MailActesNotifications\MailerSymfony;
use S2low\Services\MailActesNotifications\MailerSymfonyFactory;
use S2lowLegacy\Class\actes\ActesEnvelopeSQL;
use S2lowLegacy\Class\actes\ActesNotification;
use S2lowLegacy\Class\actes\ActesRetriever;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Class\actes\ActeTamponne;
use S2lowLegacy\Class\actes\BordereauPdfGenerator;
use Psr\Log\LoggerInterface;
use S2lowLegacy\Class\TmpFolder;
use S2lowLegacy\Model\AuthoritySQL;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

class ActesNotificationsTest extends S2lowTestCase
{
    private TmpFolder $tmpFolder;
    private MailerSymfony $mailer;
    private MailerSymfonyFactory $mailerFactory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deleteZip();
        $this->tmpFolder = new TmpFolder();
        $this->tmpFolderPath = $this->tmpFolder->create();

        $this->mailer = $this->getMockBuilder(MailerSymfony::class)
            ->disableOriginalConstructor()->getMock();

        $this->mailerFactory = $this->getMockBuilder(MailerSymfonyFactory::class)
            ->disableOriginalConstructor()->getMock();
    }

    /**
     * This method is called after each test.
     */
    public function tearDown(): void
    {
        $this->tmpFolder->delete($this->tmpFolderPath);
        parent::tearDown();
    }

    public function testNotifyWithWrongZipWillSendMailAnyway()
    {
        $this->mailer->method("sendMailWithHtml")->willReturn(true);
        $this->mailerFactory->method("getInstance")->willReturn($this->mailer);

        $this->createTransaction();
        $actesNotification = $this->createActesNotification($this->mailerFactory);
        $projectDirectory = self::getContainer()->getParameter('kernel.project_dir');

        $this->mailer->expects($this->exactly(3))->method('sendMailWithHtml');

        $actesNotification->sendAutomaticNotification();
    }

    /**
     * @throws Exception
     */
    public function testNotifyDoesNotRunCommandFromArchiveName(): void
    {
        $this->mailer->method('sendMailWithHtml')->willReturn(true);
        $this->mailerFactory->method('getInstance')->willReturn($this->mailer);

        // A file name cannot hold a "/": the injected command writes relative to the working directory
        $archiveName = 'abc-TACT-x;touch pwned;.tar.gz';
        $archivePath = self::getContainer()->getParameter('app.actes.files_upload_root') . "/$archiveName";
        copy(
            __DIR__ . '/../../../test/PHPUnit/class/actes/fixtures/abc-TACT--000000000--20170803-16.tar.gz',
            $archivePath,
        );
        $marker = $this->tmpFolderPath . '/pwned';
        $previousDir = getcwd();
        chdir($this->tmpFolderPath);

        try {
            $this->createTransaction($archiveName);
            $actesNotification = $this->createActesNotification($this->mailerFactory);
            $actesNotification->sendAutomaticNotification();

            static::assertFileDoesNotExist($marker);
        } finally {
            chdir($previousDir);
            unlink($archivePath);
        }
    }

    private function createTransaction(string $archiveName = "abc-TACT--000000000--20170803-16.tar.gz"): int
    {
        $status = 4;
        $userId = 13;
        $authorityId = 1;

        $sql = "INSERT INTO actes_envelopes(user_id,siren,department,email,file_path) VALUES(?,'123456789','034',?,?) returning ID";
        $envelope_id = $this->getSQLQuery()->queryOne(
            $sql,
            $userId,
            'eric@sigmalis.com',
            $archiveName
        );
        $sql = "INSERT INTO actes_transactions(envelope_id,last_status_id,user_id,authority_id,decision_date,number,nature_code,auto_broadcasted,type,broadcast_emails,broadcast_send_sources) VALUES (?,?,?,?,?,?,?,?,?,?,1) returning ID;";
        $transaction_id = $this->getSQLQuery()->queryOne(
            $sql,
            $envelope_id,
            $status,
            $userId,
            $authorityId,
            "2017-07-01",
            "20170728C",
            3,
            0,
            '1',
            'toto@toto.fr,foo@foo.fr'
        );
        $sql = 'INSERT INTO actes_transactions_workflow(transaction_id, status_id, date, message, flux_retour) VALUES (?,?,now(),?,?)';
        $this->getSQLQuery()->queryOne($sql, $transaction_id, $status, 'Creation', '');
        $actesTransactionsSQL = self::getContainer()->get(ActesTransactionsSQL::class);
        $actesTransactionsSQL->updateStatus($transaction_id, 4, "test");

        return $transaction_id;
    }

    public function testTheApplicationMailerSendsTheRenderedNotificationToEachRecipient(): void
    {
        $this->createTransaction();
        $actesNotification = $this->createActesNotification(self::getContainer()->get(MailerSymfonyFactory::class));

        $actesNotification->sendAutomaticNotification();

        self::assertEmailCount(3);
        $notification = self::getMailerMessage();
        self::assertEmailAddressContains($notification, 'To', 'eric@sigmalis.com');
        self::assertEmailHeaderSame($notification, 'Subject', "[SIMULATION] [Bourg-en-Bresse] Notification concernant l'acte 20170728C");
        self::assertEmailHtmlBodyContains($notification, "L'acte de référence interne 20170728C a été acquitté");
    }

    private function createActesNotification(MailerSymfonyFactory $mailerFactory): ActesNotification
    {

        return new ActesNotification(
            self::getContainer()->get('app.localFileResolver.acte_enveloppe'),
            self::getContainer()->get('app.store.file.acte_enveloppe'),
            self::getContainer()->get(ActesTransactionsSQL::class),
            self::getContainer()->get(ActeTamponne::class),
            self::getContainer()->get(AuthoritySQL::class),
            self::getContainer()->get(ActesEnvelopeSQL::class),
            $mailerFactory,
            $this->s2lowLogger,
            self::getContainer()->getParameter('app.actes_appli_trigramme'),
            self::getContainer()->get(BordereauPdfGenerator::class),
            self::getContainer()->get(Environment::class),
            self::getContainer()->getParameter('app.use_prod_notifications'),
            self::getContainer()->getParameter('app.log_issuer_name'),
        );
    }

    /**
     * @throws Exception
     */
    public function testNotify()
    {
        $this->mailer
            ->method('addRecipient')
            ->withConsecutive(['eric@sigmalis.com'], ['toto@toto.fr'], ['foo@foo.fr'])
            ->willReturn(true);
        $this->mailer
            ->method('addFile')
            ->withConsecutive(
                [$this->matchesRegularExpression('#034-000000000-20170801-20170803E-AI-1-1_0.xml$#')],
                [$this->matchesRegularExpression('#034-000000000-20170801-20170803E-AI-1-1_1.pdf$#')],
                [$this->matchesRegularExpression('#TACT--000000000--20170803-16.xml$#')],
                [$this->matchesRegularExpression('#034-000000000-20170801-20170803E-AI-1-1_0.xml$#')],
                [$this->matchesRegularExpression('#034-000000000-20170801-20170803E-AI-1-1_1.pdf$#')],
                [$this->matchesRegularExpression('#TACT--000000000--20170803-16.xml$#')]
            )
            ->willReturn(true);

        $transaction_id = $this->createTransaction();

        $actesNotification = $this->createActesNotification($this->mailerFactory);
        $actesNotification->sendAutomaticNotification();

        $this->assertTrue(
            $this->testHandler->hasRecord(
                "Notification de la transaction $transaction_id",
                Level::Info
            )
        );
    }

    public function testNotifyWithWrongZipWillnotAddFiles()
    {
        $projectDirectory = self::getContainer()->getParameter('kernel.project_dir');

        $this->mailer->expects($this->never())->method('addFile');

        $actesNotification = $this->createActesNotification($this->mailerFactory);
        $actesNotification->sendAutomaticNotification();
    }

    public function testNotifyWithWrongZipWillLogErrors()
    {
        $projectDirectory = self::getContainer()->getParameter('kernel.project_dir');

        $this->mailer->expects($this->never())->method('addFile');
        $this->createTransaction();
        $actesNotification = $this->createActesNotification($this->mailerFactory);
        $actesNotification->sendAutomaticNotification();

        $this->assertTrue(
            $this->testHandler->hasRecordThatContains(
                "Erreur lors de la décompression",
                Level::Warning
            )
        );
    }

    private function deleteZip()
    {
        $fileSystem = self::getContainer()->get(Filesystem::class);
        $tmpdir = sys_get_temp_dir();

        $fileSystem->remove($tmpdir . '/abc-TACT--000000000--20170803-16.tar.gz');
    }
}
