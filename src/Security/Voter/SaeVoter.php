<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class SaeVoter implements VoterInterface
{
    public function __construct(
        private TransactionVoter $transactionVoter,
        private ArchiveSendingRule $archiveSendingRule,
    ) {
    }

    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        $vote = self::ACCESS_ABSTAIN;
        foreach ($attributes as $attribute) {
            if (! $attribute instanceof SaeAttribute) {
                continue;
            }
            $user = $token->getUser();
            if ($user instanceof SecurityUser && $this->isGranted($token, $user, $subject, $attribute)) {
                return self::ACCESS_GRANTED;
            }
            $vote = self::ACCESS_DENIED;
        }

        return $vote;
    }

    private function isGranted(TokenInterface $token, SecurityUser $user, mixed $subject, SaeAttribute $attribute): bool
    {
        return match ($attribute) {
            SaeAttribute::ChangeStatus => $subject instanceof SaeStatusChange && $this->canChangeStatus($token, $user, $subject),
            SaeAttribute::SendToArchive => $subject instanceof TransactionToArchive
                && $this->archiveSendingRule->allows(new ArchiveRequester($user->getId(), $user->getRoleEnum(), $user->getAuthorityId()), $subject),
        };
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
