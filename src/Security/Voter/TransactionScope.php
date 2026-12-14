<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

final readonly class TransactionScope
{
    public function __construct(
        public ?int $authorId,
        public ?int $authorityId,
        public ModuleRights $connectedUserRights,
    ) {
    }
}
