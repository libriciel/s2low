<?php

declare(strict_types=1);

namespace S2low\Services\Helios;

use Psr\Log\LoggerInterface;
use S2low\Enum\HeliosStatus;
use S2low\Exceptions\UnknownHeliosStatusException;
use S2low\Repository\HeliosTransactionRepository;

final class HeliosLatestStatusCheck
{
    public function __construct(
        private readonly HeliosTransactionRepository $heliosTransactionRepository,
        private readonly HeliosStatusChange $heliosStatusChange,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function matchesOrSetsErrorOnUnknownStatus(int $transactionId, HeliosStatus $expectedStatus): bool
    {
        try {
            return $this->heliosTransactionRepository->latestHistoryEntry($transactionId)?->status() === $expectedStatus;
        } catch (UnknownHeliosStatusException $unknownStatus) {
            $this->logger->error($unknownStatus->getMessage(), ['exception' => $unknownStatus]);
            $this->heliosStatusChange->change($transactionId, HeliosStatus::ERREUR->value, $unknownStatus->getMessage());
            return false;
        }
    }
}
