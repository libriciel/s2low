<?php

declare(strict_types=1);

namespace S2low\Tests\Command\Admin;

use S2low\Services\MailActesNotifications\MailerSymfonyFactory;
use S2lowTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class RapportHistoriqueCollectiviteTest extends S2lowTestCase
{
    private const string UNKNOWN_AUTHORITY_ID = '2147483000';

    /** @var list<Email> */
    private array $sentEmails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $sentEmails = &$this->sentEmails;
        $mailer = new class ($sentEmails) implements MailerInterface {
            public function __construct(private array &$sentEmails)
            {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sentEmails[] = $message;
            }
        };
        self::getContainer()->set(MailerSymfonyFactory::class, new MailerSymfonyFactory($mailer, 'tdt@s2low.invalid'));
    }

    public function testTheReportNamesTheAuthorityAndPrintsItsSiren(): void
    {
        $output = $this->runReport('1');

        self::assertSame("123456789\n", $output);
        self::assertCount(1, $this->sentEmails);
        self::assertSame('Rapport taille historique collectivite Bourg-en-Bresse', $this->sentEmails[0]->getSubject());
        self::assertStringStartsWith(
            "---------------------------------\nid : 1 \nnom de la collectivite : Bourg-en-Bresse\n",
            $this->sentEmails[0]->getTextBody()
        );
    }

    public function testTheReportOfAnUnknownAuthorityIsStillSentWithAnEmptyName(): void
    {
        $output = $this->runReport(self::UNKNOWN_AUTHORITY_ID);

        self::assertSame("\n", $output);
        self::assertCount(1, $this->sentEmails);
        self::assertSame('Rapport taille historique collectivite ', $this->sentEmails[0]->getSubject());
        self::assertSame(
            "---------------------------------\nid : " . self::UNKNOWN_AUTHORITY_ID . " \nnom de la collectivite : \n"
            . "Il n'y a pas d'actes\nIl n'y a pas de PES_ALLER\n",
            $this->sentEmails[0]->getTextBody()
        );
    }

    private function runReport(string $authorityId): string
    {
        $command = (new Application(self::$kernel))->find('admin:rapport-historique-collectivite');
        ob_start();
        (new CommandTester($command))->execute(['authority_id' => $authorityId]);

        return (string) ob_get_clean();
    }
}
