<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\DTO\AdministeringGroups;

final readonly class AuthorityScope
{
    private function __construct(
        public ?int $authorityId,
        public AdministeringGroups $administeringGroups,
    ) {
    }

    public static function existing(int $authorityId, AdministeringGroups $administeringGroups): self
    {
        return new self($authorityId, $administeringGroups);
    }

    public static function unknown(): self
    {
        return new self(null, AdministeringGroups::none());
    }
}
