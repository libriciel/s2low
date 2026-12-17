<?php

declare(strict_types=1);

namespace S2low\Exceptions;

use UnexpectedValueException;

final class UnknownActesStatusException extends UnexpectedValueException
{
    public static function inCurrentStatusColumn(int $transactionId, int $statusId): self
    {
        return new self("Transaction Actes $transactionId : statut $statusId inconnu (last_status_id)");
    }

    public static function inHistoryEntry(int $transactionId, int $historyId, int $statusId): self
    {
        return new self(
            "Transaction Actes $transactionId : statut $statusId inconnu (actes_transactions_workflow $historyId)"
        );
    }
}
