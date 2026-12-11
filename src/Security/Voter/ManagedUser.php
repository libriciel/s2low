<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\DTO\AdministeringGroups;
use S2low\Enum\UserRole;

final readonly class ManagedUser
{
    public ?UserRole $role;

    public function __construct(
        string $role,
        public int $authorityId,
        public AdministeringGroups $authorityAdministeringGroups,
    ) {
        $this->role = UserRole::tryFrom($role);
    }
}
