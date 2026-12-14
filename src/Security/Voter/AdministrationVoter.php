<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class AdministrationVoter implements VoterInterface
{
    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        $vote = self::ACCESS_ABSTAIN;
        foreach ($attributes as $attribute) {
            if (! $attribute instanceof AdministrationAttribute) {
                continue;
            }
            if ($this->isGranted($token->getUser(), $attribute)) {
                return self::ACCESS_GRANTED;
            }
            $vote = self::ACCESS_DENIED;
        }

        return $vote;
    }

    private function isGranted(mixed $user, AdministrationAttribute $attribute): bool
    {
        $role = $user instanceof SecurityUser ? $user->getRoleEnum() : null;
        if ($role === null) {
            return false;
        }

        return match ($attribute) {
            AdministrationAttribute::AnyAdmin => $role->isAnyAdmin(),
            AdministrationAttribute::SuperAdmin => $role->isSuperAdmin(),
            AdministrationAttribute::GroupOrSuperAdmin => $role->isGroupOrSuperAdmin(),
            AdministrationAttribute::AuthorityAdmin => $role->isAuthorityAdmin(),
            AdministrationAttribute::Archivist => $role->isArchivist(),
        };
    }
}
