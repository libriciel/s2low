<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

final readonly class TransactionToArchive
{
    public function __construct(
        public ?int $authorId,
        public ?int $authorityId,
    ) {
    }

    public function isAuthoredBy(int $userId): bool
    {
        return $this->authorId !== null && $this->authorId === $userId;
    }
}
