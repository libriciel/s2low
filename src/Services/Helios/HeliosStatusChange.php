<?php

declare(strict_types=1);

namespace S2low\Services\Helios;

use Doctrine\DBAL\Connection;

final class HeliosStatusChange
{
    private const int MESSAGE_MAX_LENGTH = 512;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function change(int $transactionId, int $statusId, string $message): int
    {
        return $this->connection->transactional(
            fn (): int => $this->appendHistoryAndSetCurrentStatus($transactionId, $statusId, $message)
        );
    }

    public function resynchronizeFromHistory(int $transactionId): int
    {
        $latestStatusId = $this->connection->fetchOne(
            <<<SQL
                SELECT status_id
                FROM helios_transactions_workflow
                WHERE transaction_id = ?
                ORDER BY date DESC, id DESC
                LIMIT 1
                SQL,
            [$transactionId]
        );
        // Sans historique, false est lié comme '' et PostgreSQL lève SQLSTATE 22P02, comme avant le point unique.
        $this->setCurrentStatus($transactionId, $latestStatusId);
        return $latestStatusId;
    }

    private function appendHistoryAndSetCurrentStatus(int $transactionId, int $statusId, string $message): int
    {
        $historyId = $this->connection->fetchOne(
            <<<SQL
                INSERT INTO helios_transactions_workflow (transaction_id, status_id, date, message)
                VALUES (?, ?, ?, ?)
                RETURNING id
                SQL,
            [$transactionId, $statusId, date('Y-m-d H:i:s'), mb_substr($message, 0, self::MESSAGE_MAX_LENGTH)]
        );
        $this->setCurrentStatus($transactionId, $statusId);
        return $historyId;
    }

    private function setCurrentStatus(int $transactionId, int|false $statusId): void
    {
        $this->connection->executeStatement(
            'UPDATE helios_transactions SET last_status_id = ? WHERE id = ?',
            [$statusId, $transactionId]
        );
    }
}
