<?php

declare(strict_types=1);

namespace S2low\Services\Actes;

use Psr\Log\LoggerInterface;
use S2low\DTO\ActesStatusHistoryEntry;
use S2low\Enum\ActesStatus;
use S2low\Exceptions\UnknownActesStatusException;

final class ActesUnknownStatusErrorRecorder
{
    public function __construct(
        private readonly ActesStatusChange $actesStatusChange,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function record(int $transactionId, UnknownActesStatusException $unknownStatus): void
    {
        $this->logger->error($unknownStatus->getMessage(), ['exception' => $unknownStatus]);
        $this->actesStatusChange->change(
            $transactionId,
            ActesStatus::ERREUR->value,
            ActesStatusHistoryEntry::writtenNow($unknownStatus->getMessage())
        );
    }
}
