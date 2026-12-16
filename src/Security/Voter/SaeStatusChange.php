<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

final readonly class SaeStatusChange
{
    private function __construct(
        public ?int $transactionAuthorityId,
        public ?TransactionScope $authorTransaction,
    ) {
    }

    public static function of(?int $transactionAuthorityId, TransactionScope $authorTransaction): self
    {
        return new self($transactionAuthorityId, $authorTransaction);
    }

    public static function ofUnknownTransaction(): self
    {
        return new self(null, null);
    }
}
