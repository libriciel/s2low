<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class SaeVoter implements VoterInterface
{
    public function __construct(private TransactionVoter $transactionVoter)
    {
    }

    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        if (! in_array(SaeAttribute::ChangeStatus, $attributes, true)) {
            return self::ACCESS_ABSTAIN;
        }
        $user = $token->getUser();
        if (! $user instanceof SecurityUser || ! $subject instanceof SaeStatusChange) {
            return self::ACCESS_DENIED;
        }

        return $this->canChangeStatus($token, $user, $subject) ? self::ACCESS_GRANTED : self::ACCESS_DENIED;
    }

    private function canChangeStatus(TokenInterface $token, SecurityUser $user, SaeStatusChange $change): bool
    {
        if ($user->isArchivist()) {
            return $change->transactionAuthorityId !== null && $change->transactionAuthorityId === $user->getAuthorityId();
        }
        if (! $user->isAnyAdmin()) {
            return false;
        }
        if ($change->authorTransaction === null) {
            return true;
        }

        return $this->transactionVoter->vote($token, $change->authorTransaction, [TransactionAttribute::View]) === self::ACCESS_GRANTED;
    }
}
