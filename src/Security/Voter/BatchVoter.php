<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class BatchVoter implements VoterInterface
{
    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        $vote = self::ACCESS_ABSTAIN;
        foreach ($attributes as $attribute) {
            if (! $attribute instanceof BatchAttribute) {
                continue;
            }
            $user = $token->getUser();
            if ($user instanceof SecurityUser && $subject instanceof BatchScope && $this->isGranted($user, $subject, $attribute)) {
                return self::ACCESS_GRANTED;
            }
            $vote = self::ACCESS_DENIED;
        }

        return $vote;
    }

    private function isGranted(SecurityUser $user, BatchScope $batch, BatchAttribute $attribute): bool
    {
        return match ($attribute) {
            BatchAttribute::Manage => $user->isSuperAdmin() || $this->isOwnedOrAdministeredBy($user, $batch),
            BatchAttribute::ProcessFile => $this->isOwnedOrAdministeredBy($user, $batch),
        };
    }

    private function isOwnedOrAdministeredBy(SecurityUser $user, BatchScope $batch): bool
    {
        $isAdministeredBy = $user->isAuthorityAdmin()
            && $batch->ownerAuthorityId !== null
            && $batch->ownerAuthorityId === $user->getAuthorityId();

        return $isAdministeredBy || ($batch->ownerId !== null && $batch->ownerId === $user->getId());
    }
}
