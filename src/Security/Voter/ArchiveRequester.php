<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Enum\UserRole;

final readonly class ArchiveRequester
{
    public function __construct(
        public int $id,
        public ?UserRole $role,
        public ?int $authorityId,
    ) {
    }
}
