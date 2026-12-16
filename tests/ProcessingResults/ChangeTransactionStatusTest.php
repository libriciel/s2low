<?php

declare(strict_types=1);

namespace S2low\Tests\ProcessingResults;

use Monolog\Level;
use Psr\Log\LoggerInterface;
use S2low\Exceptions\PesEntrantSavingException;
use S2low\Infrastructure\Directory;
use S2low\ProcessingResults\ChangeTransactionStatus;
use S2lowTestCase;
use SplFileObject;

final class ChangeTransactionStatusTest extends S2lowTestCase
{
    private const int TRANSACTION_ID = 4400;
    private const int TRANSMIS = 3;
    private const int ACQUITTE = 4;
    private const string ACQUIT_FILENAME = 'PES_ACQUIT_4400.xml';
    private const string ACQUIT_CONTENT = '<PES_ACQUIT/>';
    private const string MESSAGE = 'Acquittement reçu';

    private string $incomingPath;
    private string $responsePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->incomingPath = $this->tmpPathFolder . '/incoming';
        $this->responsePath = $this->tmpPathFolder . '/responses';
        mkdir($this->incomingPath);
        mkdir($this->responsePath);
        file_put_contents($this->incomingPath . '/' . self::ACQUIT_FILENAME, self::ACQUIT_CONTENT);

        self::getContainer()->set(LoggerInterface::class, $this->logger);
        self::getContainer()->set('app.heliosResponseDirectory', new Directory($this->responsePath));

        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 10:00:00+01', ?)",
            self::TRANSACTION_ID,
            self::TRANSMIS
        );
        $this->getSQLQuery()->query(
            "INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, '2020-01-02 10:00:00+01', 'Transmis')",
            self::TRANSACTION_ID,
            self::TRANSMIS
        );
    }

    public function testCommitWritesStatusHistoryAndAcquitFilenameThenMovesTheFile(): void
    {
        $before = time();

        $this->changeTransactionStatus()->execute(
            self::TRANSACTION_ID,
            self::ACQUITTE,
            self::MESSAGE,
            new SplFileObject($this->incomingPath . '/' . self::ACQUIT_FILENAME)
        );

        $after = time();
        $transaction = $this->transaction();
        self::assertSame(self::ACQUITTE, $transaction['last_status_id']);
        self::assertSame(self::ACQUIT_FILENAME, $transaction['acquit_filename']);
        $history = $this->history();
        self::assertCount(2, $history);
        self::assertSame(self::ACQUITTE, $history[1]['status_id']);
        self::assertSame(self::MESSAGE, $history[1]['message']);
        self::assertGreaterThanOrEqual($before, $history[1]['epoch']);
        self::assertLessThanOrEqual($after, $history[1]['epoch']);
        self::assertFileDoesNotExist($this->incomingPath . '/' . self::ACQUIT_FILENAME);
        self::assertSame(self::ACQUIT_CONTENT, file_get_contents($this->responsePath . '/' . self::ACQUIT_FILENAME));
        self::assertTrue($this->testHandler->hasRecord(self::MESSAGE, Level::Info));
    }

    public function testFailedRenameRollsBackStatusHistoryAndAcquitFilename(): void
    {
        $existingTarget = $this->responsePath . '/' . self::ACQUIT_FILENAME;
        file_put_contents($existingTarget, 'fichier déjà présent');

        try {
            $this->changeTransactionStatus()->execute(
                self::TRANSACTION_ID,
                self::ACQUITTE,
                self::MESSAGE,
                new SplFileObject($this->incomingPath . '/' . self::ACQUIT_FILENAME)
            );
            self::fail('PesEntrantSavingException attendue');
        } catch (PesEntrantSavingException $exception) {
            self::assertSame(
                '[Symfony\Component\Filesystem\Exception\IOException] Cannot rename because the target "'
                . $existingTarget . '" already exists.',
                $exception->getMessage()
            );
        }

        $transaction = $this->transaction();
        self::assertSame(self::TRANSMIS, $transaction['last_status_id']);
        self::assertNull($transaction['acquit_filename']);
        self::assertCount(1, $this->history());
        self::assertSame(self::ACQUIT_CONTENT, file_get_contents($this->incomingPath . '/' . self::ACQUIT_FILENAME));
        self::assertSame('fichier déjà présent', file_get_contents($existingTarget));
    }

    private function changeTransactionStatus(): ChangeTransactionStatus
    {
        return self::getContainer()->get(ChangeTransactionStatus::class);
    }

    private function transaction(): array
    {
        return $this->getSQLQuery()->queryOne(
            'SELECT last_status_id, acquit_filename FROM helios_transactions WHERE id = ?',
            self::TRANSACTION_ID
        );
    }

    private function history(): array
    {
        return $this->getSQLQuery()->query(
            'SELECT status_id, message, extract(epoch FROM date)::integer AS epoch FROM helios_transactions_workflow WHERE transaction_id = ? ORDER BY id',
            self::TRANSACTION_ID
        );
    }
}
