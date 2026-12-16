<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use Doctrine\DBAL\Connection;
use S2lowLegacy\Lib\SQLQuery;

trait ActesStatusTestData
{
    private function connection(): Connection
    {
        return self::getContainer()->get(SQLQuery::class)->getConnection();
    }

    private function insertTransaction(?int $lastStatusId, int $type = 1): int
    {
        $envelopeId = (int)$this->connection()->fetchOne(
            "INSERT INTO actes_envelopes(user_id, siren, department, submission_date) VALUES (13, '000000000', '034', '2020-03-10 10:00:00+01') RETURNING id"
        );

        return (int)$this->connection()->fetchOne(
            <<<SQL
            INSERT INTO actes_transactions(envelope_id, last_status_id, user_id, authority_id, type, number, nature_code, decision_date, unique_id, classification)
            VALUES (?, ?, 13, 1, ?, '2020-001', 1, '2020-03-09', '034-000000000-20200309-2020-001-DE', '1.1')
            RETURNING id
            SQL,
            [$envelopeId, $lastStatusId, (string)$type]
        );
    }

    private function insertHistory(int $transactionId, int $statusId, string $date, string $message = ''): int
    {
        return (int)$this->connection()->fetchOne(
            'INSERT INTO actes_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, ?, ?) RETURNING id',
            [$transactionId, $statusId, $date, $message]
        );
    }

    private function currentStatusColumn(int $transactionId): ?int
    {
        $value = $this->connection()->fetchOne('SELECT last_status_id FROM actes_transactions WHERE id = ?', [$transactionId]);

        return $value === null ? null : (int)$value;
    }

    /**
     * @return list<array{id: int, status_id: int, message: ?string, date: string, flux_retour: ?string}>
     */
    private function historyOf(int $transactionId): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT id, status_id, message, date, flux_retour FROM actes_transactions_workflow WHERE transaction_id = ? ORDER BY id',
            [$transactionId]
        );

        return array_map(
            static fn(array $row): array => [
                'id' => (int)$row['id'],
                'status_id' => (int)$row['status_id'],
                'message' => $row['message'],
                'date' => (string)$row['date'],
                'flux_retour' => is_resource($row['flux_retour']) ? (string)stream_get_contents($row['flux_retour']) : $row['flux_retour'],
            ],
            $rows
        );
    }

    /**
     * @return list<int>
     */
    private function historyStatusesOf(int $transactionId): array
    {
        return array_column($this->historyOf($transactionId), 'status_id');
    }

    /**
     * @param list<string> $warnings
     */
    private static function callCollectingWarnings(callable $call, array &$warnings): mixed
    {
        set_error_handler(
            static function (int $level, string $message) use (&$warnings): bool {
                $warnings[] = $message;

                return true;
            },
            E_WARNING
        );
        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }

    private static function assertWrittenBetween(string $before, string $after, string $storedDate): void
    {
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}[+-]\d{2}$/', $storedDate);
        $wallClock = substr($storedDate, 0, 19);
        self::assertGreaterThanOrEqual($before, $wallClock);
        self::assertLessThanOrEqual($after, $wallClock);
    }
}
