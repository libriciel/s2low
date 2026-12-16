<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Enum\AdministeredModule;

final readonly class GroupModules
{
    /**
     * @param list<AdministeredModule> $administeredModules
     */
    public function __construct(
        public int $groupId,
        public AdministeredModule $module,
        public array $administeredModules,
    ) {
    }
}
