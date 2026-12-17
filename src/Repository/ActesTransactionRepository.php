<?php

declare(strict_types=1);

namespace S2low\Repository;

use Doctrine\DBAL\Connection;
use S2low\DTO\ActesRecordedStatus;
use S2low\Enum\ActesStatus;
use S2low\Exceptions\TransactionNotFoundException;
use S2low\Exceptions\UnknownActesStatusException;

final class ActesTransactionRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function findRow(int $transactionId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM actes_transactions WHERE id = ?', [$transactionId]);

        return $row === false ? null : $row;
    }

    public function currentStatus(int $transactionId): ?ActesStatus
    {
        $row = $this->connection->fetchAssociative(
            'SELECT last_status_id FROM actes_transactions WHERE id = ?',
            [$transactionId]
        );
        if ($row === false) {
            throw new TransactionNotFoundException("Transaction Actes $transactionId introuvable");
        }
        if ($row['last_status_id'] === null) {
            return null;
        }

        return ActesStatus::tryFrom($row['last_status_id'])
            ?? throw UnknownActesStatusException::inCurrentStatusColumn($transactionId, $row['last_status_id']);
    }

    public function latestHistoryRow(int $transactionId): ?array
    {
        $row = $this->connection->fetchAssociative(
            <<<SQL
                SELECT *
                FROM actes_transactions_workflow
                WHERE transaction_id = ?
                ORDER BY date DESC, id DESC
                LIMIT 1
                SQL,
            [$transactionId]
        );

        return $row === false ? null : $row;
    }

    public function latestDatedHistoryEntry(int $transactionId): ?ActesRecordedStatus
    {
        $row = $this->connection->fetchAssociative(
            <<<SQL
                SELECT id, transaction_id, status_id, date, message
                FROM actes_transactions_workflow atw
                WHERE transaction_id = ?
                  AND date = (SELECT MAX(date) FROM actes_transactions_workflow atw2 WHERE atw2.transaction_id = atw.transaction_id)
                ORDER BY id DESC
                LIMIT 1
                SQL,
            [$transactionId]
        );
        if ($row === false) {
            return null;
        }

        return new ActesRecordedStatus(
            $row['id'],
            $row['transaction_id'],
            $row['status_id'],
            $row['date'],
            $row['message'],
        );
    }

    public function history(int $transactionId): array
    {
        return $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT id, status_id, date, message
                FROM actes_transactions_workflow
                WHERE transaction_id = ?
                ORDER BY date, id ASC
                SQL,
            [$transactionId]
        );
    }
}
