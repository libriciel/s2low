<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Enum\AdministeredModule;
use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class AuthorityVoter implements VoterInterface
{
    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        $vote = self::ACCESS_ABSTAIN;
        foreach ($attributes as $attribute) {
            if (! $attribute instanceof AuthorityAttribute) {
                continue;
            }
            $user = $token->getUser();
            if ($user instanceof SecurityUser && $subject instanceof AuthorityScope && $this->isGranted($user, $subject, $attribute)) {
                return self::ACCESS_GRANTED;
            }
            $vote = self::ACCESS_DENIED;
        }

        return $vote;
    }

    private function isGranted(SecurityUser $user, AuthorityScope $authority, AuthorityAttribute $attribute): bool
    {
        return match ($attribute) {
            AuthorityAttribute::Administer => $this->canAdminister($user, $authority),
            AuthorityAttribute::AccessHelios => $this->canAccessHelios($user, $authority),
            AuthorityAttribute::Own => $this->isTheAuthorityOf($user, $authority),
            AuthorityAttribute::AdministerWithoutGrouplessRestriction => $this->canAdministerWithoutGrouplessRestriction($user, $authority),
            AuthorityAttribute::AdministerActes => $this->canAdministerActes($user, $authority),
        };
    }

    private function canAdministerWithoutGrouplessRestriction(SecurityUser $user, AuthorityScope $authority): bool
    {
        if (! $user->isAnyAdmin()) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }
        if ($user->isGroupAdmin()) {
            $administeredGroupId = $user->getAdministeredGroupId();

            return $administeredGroupId === null
                || $authority->authorityId === null
                || $authority->administeringGroups->isAdministeredBy($administeredGroupId);
        }

        return $this->isTheAuthorityOf($user, $authority);
    }

    private function canAdministerActes(SecurityUser $user, AuthorityScope $authority): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        $administeredGroupId = $user->getAdministeredGroupId();

        return $administeredGroupId !== null
            && $authority->administeringGroups->administers(AdministeredModule::ACTES, $administeredGroupId);
    }

    private function canAdminister(SecurityUser $user, AuthorityScope $authority): bool
    {
        if (! $user->isAnyAdmin()) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }
        $administeredGroupId = $user->getAdministeredGroupId();
        if ($administeredGroupId !== null) {
            return $authority->administeringGroups->isAdministeredBy($administeredGroupId);
        }

        return $authority->authorityId === $user->getAuthorityId();
    }

    private function canAccessHelios(SecurityUser $user, AuthorityScope $authority): bool
    {
        if ($user->isSuperAdmin() || $this->isTheAuthorityOf($user, $authority)) {
            return true;
        }
        $administeredGroupId = $user->getAdministeredGroupId();

        return $administeredGroupId !== null
            && $authority->administeringGroups->administers(AdministeredModule::HELIOS, $administeredGroupId);
    }

    private function isTheAuthorityOf(SecurityUser $user, AuthorityScope $authority): bool
    {
        return $authority->authorityId !== null && $authority->authorityId === $user->getAuthorityId();
    }
}
