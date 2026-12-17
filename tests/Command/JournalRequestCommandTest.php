<?php

declare(strict_types=1);

namespace S2low\Tests\Command;

use Psr\Log\NullLogger;
use S2low\Command\JournalRequestCommand;
use S2low\Repository\UserRepository;
use S2low\Services\MailActesNotifications\MailerSymfonyFactory;
use S2lowLegacy\Lib\SQLQuery;
use S2lowLegacy\Model\LogsHistoriqueSQL;
use S2lowLegacy\Model\LogsRequestData;
use S2lowLegacy\Model\LogsRequestSQL;
use S2lowTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use UnexpectedValueException;

final class JournalRequestCommandTest extends S2lowTestCase
{
    private const int REQUESTER_ID = 50;

    /** @var list<Email> */
    private array $sentEmails = [];
    private string $exportDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->exportDirectory = sys_get_temp_dir() . '/journal-request-' . bin2hex(random_bytes(4));
        mkdir($this->exportDirectory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->exportDirectory . '/*') ?: []);
        rmdir($this->exportDirectory);
        parent::tearDown();
    }

    public function testMailsTheRequesterThatTheJournalIsAvailable(): void
    {
        $requestId = $this->requestJournal();

        $this->runCommand();

        self::assertCount(1, $this->sentEmails);
        self::assertSame('eric+user+commun-certif-150@with-certif.com', $this->sentEmails[0]->getTo()[0]->getAddress());
        self::assertSame('[S2LOW] Journal disponible', $this->sentEmails[0]->getSubject());
        self::assertFileExists($this->exportDirectory . "/$requestId.csv");
    }

    public function testFailsWhenTheRequesterHasAnUnknownRole(): void
    {
        $this->requestJournal();
        $this->sqlQuery()->query("UPDATE users SET role = 'XXX' WHERE id = ?", self::REQUESTER_ID);

        try {
            $this->runCommand();
            self::fail('Une exception était attendue');
        } catch (UnexpectedValueException $exception) {
            self::assertStringStartsWith('Rôle XXX inconnu', $exception->getMessage());
        }
        self::assertSame([], $this->sentEmails);
    }

    private function requestJournal(): int
    {
        $request = new LogsRequestData();
        $request->user_id_demandeur = self::REQUESTER_ID;
        $request->authority_id = 1;
        $request->date_debut = '2026-12-01';
        $request->date_fin = '2026-12-17';

        return self::getContainer()->get(LogsRequestSQL::class)->newRequest($request);
    }

    private function runCommand(): void
    {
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
        $command = new JournalRequestCommand(
            self::getContainer()->get(LogsHistoriqueSQL::class),
            self::getContainer()->get(LogsRequestSQL::class),
            self::getContainer()->get(UserRepository::class),
            new NullLogger(),
            new MailerSymfonyFactory($mailer, 'tdt@s2low.invalid'),
            $this->exportDirectory,
        );

        ob_start();
        try {
            (new CommandTester($command))->execute(['minimumExecutionTime' => 0]);
        } finally {
            ob_end_clean();
        }
    }

    private function sqlQuery(): SQLQuery
    {
        return self::getContainer()->get(SQLQuery::class);
    }
}
