<?php

namespace S2lowLegacy\Class;

use S2low\DTO\AdministeringGroups;
use S2low\Enum\AdministeredModule;
use S2low\Enum\UserRole;

class Droit
{
    public function isSuperAdmin(array $userInfo)
    {
        return UserRole::fromRole($userInfo['role'] ?? '')?->isSuperAdmin() ?? false;
    }

    public function isAnyAdmin(array $userInfo)
    {
        return UserRole::fromRole($userInfo['role'] ?? '')?->isAnyAdmin() ?? false;
    }

    public function isGroupAdmin(array $userInfo)
    {
        return UserRole::fromRole($userInfo['role'] ?? '')?->isGroupAdmin() ?? false;
    }

    public function isAuthorityAdmin(array $userInfo)
    {
        return UserRole::fromRole($userInfo['role'] ?? '')?->isAuthorityAdmin() ?? false;
    }

    /**
     * Est-ce que l'utilisateur administre le module Helios de cette collectivité ?
     *
     * Le groupe Actes ne suffit pas : il donnerait à voir les transactions Helios de collectivités
     * dont l'utilisateur n'administre pas ce module.
     */
    public function administersHelios(array $userInfo, array $authorityInfo): bool
    {
        if ($this->isSuperAdmin($userInfo)) {
            return true;
        }

        if (! $this->isGroupAdmin($userInfo)) {
            return false;
        }

        return AdministeringGroups::fromAuthorityInfo($authorityInfo)
            ->administers(AdministeredModule::HELIOS, (int)($userInfo['authority_group_id'] ?? 0));
    }
}
