<?php

declare(strict_types=1);

namespace S2low\Repository;

use Doctrine\DBAL\Connection;
use S2low\DTO\HeliosStatusHistoryEntry;
use S2low\Enum\HeliosStatus;
use S2low\Exceptions\TransactionNotFoundException;
use S2low\Exceptions\UnknownHeliosStatusException;

final class HeliosTransactionRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function findRow(int $transactionId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM helios_transactions WHERE id = ?', [$transactionId]);

        return $row === false ? null : $row;
    }

    public function currentStatus(int $transactionId): ?HeliosStatus
    {
        $row = $this->connection->fetchAssociative(
            'SELECT last_status_id FROM helios_transactions WHERE id = ?',
            [$transactionId]
        );
        if ($row === false) {
            throw new TransactionNotFoundException("Transaction Helios $transactionId introuvable");
        }
        if ($row['last_status_id'] === null) {
            return null;
        }

        return HeliosStatus::tryFrom($row['last_status_id'])
            ?? throw UnknownHeliosStatusException::inCurrentStatusColumn($transactionId, $row['last_status_id']);
    }

    public function latestHistoryEntry(int $transactionId): ?HeliosStatusHistoryEntry
    {
        $row = $this->connection->fetchAssociative(
            <<<SQL
                SELECT id, transaction_id, status_id, date, message
                FROM helios_transactions_workflow
                WHERE transaction_id = ?
                ORDER BY date DESC, id DESC
                LIMIT 1
                SQL,
            [$transactionId]
        );
        if ($row === false) {
            return null;
        }

        return new HeliosStatusHistoryEntry(
            $row['id'],
            $row['transaction_id'],
            $row['status_id'],
            $row['date'],
            $row['message'],
        );
    }
}
