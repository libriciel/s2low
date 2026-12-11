<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class GroupVoter implements VoterInterface
{
    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        if (! in_array(GroupAttribute::Administer, $attributes, true)) {
            return self::ACCESS_ABSTAIN;
        }
        $user = $token->getUser();
        if (! $user instanceof SecurityUser || ! is_int($subject)) {
            return self::ACCESS_DENIED;
        }

        return $this->canAdminister($user, $subject) ? self::ACCESS_GRANTED : self::ACCESS_DENIED;
    }

    private function canAdminister(SecurityUser $user, int $groupId): bool
    {
        return $user->isSuperAdmin() || $user->getAdministeredGroupId() === $groupId;
    }
}
