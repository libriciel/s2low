<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use Exception;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowTestCase;

final class ActesTransactionsSQLUpdateLastStatusIdTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int TRANSMIS = 3;
    private const int ACQUITTEMENT_RECU = 4;

    private function actesTransactionsSQL(): ActesTransactionsSQL
    {
        return self::getContainer()->get(ActesTransactionsSQL::class);
    }

    public function testDoesNothingWhenThereIsNoActesTransaction(): void
    {
        $this->connection()->executeStatement('DELETE FROM actes_transactions_workflow');
        $this->connection()->executeStatement('DELETE FROM actes_transactions');

        $this->actesTransactionsSQL()->updateLastStatusId();

        self::assertSame(0, (int)$this->connection()->fetchOne('SELECT count(*) FROM actes_transactions'));
    }

    public function testFailsOnTheFirstTransactionWithHistoryBecauseItRunsTheSelectWithTheUpdateParameters(): void
    {
        $this->connection()->executeStatement('DELETE FROM actes_transactions_workflow');
        $this->connection()->executeStatement('DELETE FROM actes_transactions');
        $transactionId = $this->insertTransaction(self::TRANSMIS);
        $this->insertHistory($transactionId, self::TRANSMIS, '2020-03-10 10:05:00+01');
        $this->insertHistory($transactionId, self::ACQUITTEMENT_RECU, '2020-03-11 10:05:00+01');

        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/SQLSTATE\[08P01\]/');

        $this->actesTransactionsSQL()->updateLastStatusId();
    }

    public function testWarnsThenFailsTheSameWayOnATransactionWithoutHistory(): void
    {
        $this->connection()->executeStatement('DELETE FROM actes_transactions_workflow');
        $this->connection()->executeStatement('DELETE FROM actes_transactions');
        $this->insertTransaction(self::TRANSMIS);
        $warnings = [];

        try {
            self::callCollectingWarnings(fn(): mixed => $this->actesTransactionsSQL()->updateLastStatusId(), $warnings);
            self::fail('updateLastStatusId aurait dû échouer');
        } catch (Exception $exception) {
            self::assertMatchesRegularExpression('/SQLSTATE\[08P01\]/', $exception->getMessage());
        }
        self::assertSame(['Undefined array key 0'], $warnings);
    }
}
