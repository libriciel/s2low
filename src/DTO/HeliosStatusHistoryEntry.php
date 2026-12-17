<?php

declare(strict_types=1);

namespace S2low\DTO;

use S2low\Enum\HeliosStatus;
use S2low\Exceptions\UnknownHeliosStatusException;

final readonly class HeliosStatusHistoryEntry
{
    public function __construct(
        public int $id,
        public int $transactionId,
        public int $statusId,
        public string $date,
        public string $message,
    ) {
    }

    public function status(): HeliosStatus
    {
        return HeliosStatus::tryFrom($this->statusId)
            ?? throw UnknownHeliosStatusException::inHistoryEntry($this->transactionId, $this->id, $this->statusId);
    }

    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'transaction_id' => $this->transactionId,
            'status_id' => $this->statusId,
            'date' => $this->date,
            'message' => $this->message,
        ];
    }
}
