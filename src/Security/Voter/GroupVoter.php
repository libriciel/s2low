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
        $vote = self::ACCESS_ABSTAIN;
        foreach ($attributes as $attribute) {
            if (! $attribute instanceof GroupAttribute) {
                continue;
            }
            $user = $token->getUser();
            if ($user instanceof SecurityUser && $this->isGranted($user, $subject, $attribute)) {
                return self::ACCESS_GRANTED;
            }
            $vote = self::ACCESS_DENIED;
        }

        return $vote;
    }

    private function isGranted(SecurityUser $user, mixed $subject, GroupAttribute $attribute): bool
    {
        return match ($attribute) {
            GroupAttribute::Administer => is_int($subject) && $this->canAdminister($user, $subject),
            GroupAttribute::AdministerModule => $subject instanceof GroupModules && $this->canAdministerModule($user, $subject),
        };
    }

    private function canAdminister(SecurityUser $user, int $groupId): bool
    {
        return $user->isSuperAdmin() || $user->getAdministeredGroupId() === $groupId;
    }

    private function canAdministerModule(SecurityUser $user, GroupModules $groupModules): bool
    {
        return $user->getAdministeredGroupId() === $groupModules->groupId
            && in_array($groupModules->module, $groupModules->administeredModules, true);
    }
}
