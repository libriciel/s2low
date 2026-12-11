<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Enum\UserRole;
use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class UserVoter implements VoterInterface
{
    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        if (! in_array(UserAttribute::Edit, $attributes, true)) {
            return self::ACCESS_ABSTAIN;
        }
        $editor = $token->getUser();
        if (! $editor instanceof SecurityUser || ! $subject instanceof ManagedUser) {
            return self::ACCESS_DENIED;
        }

        return $this->canEdit($editor, $subject) ? self::ACCESS_GRANTED : self::ACCESS_DENIED;
    }

    private function canEdit(SecurityUser $editor, ManagedUser $user): bool
    {
        if (! $this->canEditRole($editor, $user->role)) {
            return false;
        }
        if ($editor->isSuperAdmin()) {
            return true;
        }
        $administeredGroupId = $editor->getAdministeredGroupId();
        if ($administeredGroupId !== null && $user->authorityAdministeringGroups->isAdministeredBy($administeredGroupId)) {
            return true;
        }

        return $editor->isAuthorityAdmin() && $user->authorityId === $editor->getAuthorityId();
    }

    private function canEditRole(SecurityUser $editor, ?UserRole $role): bool
    {
        return match ($role) {
            UserRole::SuperAdministrateur => $editor->isSuperAdmin(),
            UserRole::AdministrateurGroupe => $editor->isGroupOrSuperAdmin(),
            default => true,
        };
    }
}
