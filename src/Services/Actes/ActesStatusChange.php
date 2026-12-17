<?php

declare(strict_types=1);

namespace S2low\Services\Actes;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use S2low\DTO\ActesStatusHistoryEntry;

final class ActesStatusChange
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function change(int $transactionId, int $statusId, ActesStatusHistoryEntry $entry): int
    {
        return $this->connection->transactional(
            function () use ($transactionId, $statusId, $entry): int {
                $date = $entry->date() ?? date('Y-m-d H:i:s');
                $historyId = $this->appendHistory($transactionId, $statusId, $entry->message(), $date);
                $fluxRetour = $entry->fluxRetour();
                if ($fluxRetour !== null) {
                    $this->attachFluxRetour($historyId, $fluxRetour);
                }
                $this->setCurrentStatus($transactionId, $statusId);
                return $historyId;
            }
        );
    }

    private function appendHistory(int $transactionId, int $statusId, ?string $message, string $date): int
    {
        return $this->connection->fetchOne(
            <<<SQL
                INSERT INTO actes_transactions_workflow (transaction_id, status_id, date, message)
                VALUES (?, ?, ?, ?)
                RETURNING id
                SQL,
            [$transactionId, $statusId, $date, $message]
        );
    }

    private function attachFluxRetour(int $historyId, string $fluxRetour): void
    {
        $this->connection->executeStatement(
            'UPDATE actes_transactions_workflow SET flux_retour = ? WHERE id = ?',
            [$fluxRetour, $historyId],
            [ParameterType::LARGE_OBJECT, ParameterType::INTEGER]
        );
    }

    private function setCurrentStatus(int $transactionId, int $statusId): void
    {
        $this->connection->executeStatement(
            'UPDATE actes_transactions SET last_status_id = ? WHERE id = ?',
            [$statusId, $transactionId]
        );
    }
}
