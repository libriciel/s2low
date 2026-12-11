<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class AuthorityVoter implements VoterInterface
{
    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        if (! in_array(AuthorityAttribute::Administer, $attributes, true)) {
            return self::ACCESS_ABSTAIN;
        }
        $user = $token->getUser();
        if (! $user instanceof SecurityUser || ! $subject instanceof AuthorityScope) {
            return self::ACCESS_DENIED;
        }

        return $this->canAdminister($user, $subject) ? self::ACCESS_GRANTED : self::ACCESS_DENIED;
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
}
