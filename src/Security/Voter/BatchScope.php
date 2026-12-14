<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

final readonly class BatchScope
{
    public function __construct(
        public ?int $ownerId,
        public ?int $ownerAuthorityId,
    ) {
    }
}
