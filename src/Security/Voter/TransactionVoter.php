<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class TransactionVoter implements VoterInterface
{
    public function __construct(private Colleagues $colleagues)
    {
    }

    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        $vote = self::ACCESS_ABSTAIN;
        foreach ($attributes as $attribute) {
            if (! $attribute instanceof TransactionAttribute) {
                continue;
            }
            $user = $token->getUser();
            if ($user instanceof SecurityUser && $subject instanceof TransactionScope && $this->isGranted($user, $subject, $attribute)) {
                return self::ACCESS_GRANTED;
            }
            $vote = self::ACCESS_DENIED;
        }

        return $vote;
    }

    private function isGranted(SecurityUser $user, TransactionScope $transaction, TransactionAttribute $attribute): bool
    {
        $rights = $transaction->connectedUserRights;

        return match ($attribute) {
            TransactionAttribute::View => $this->canWrite($user, $transaction)
                || ($user->isArchivist() && $this->belongsToTheAuthorityOf($user, $transaction))
                || $this->isWrittenByAColleagueOf($user, $transaction),
            TransactionAttribute::Write => $this->canWrite($user, $transaction),
            TransactionAttribute::ViewAsAuthorOrAuthorityStaff => $this->isWrittenBy($user, $transaction)
                || (($user->isAuthorityAdmin() || $user->isArchivist()) && $this->belongsToTheAuthorityOf($user, $transaction)),
            TransactionAttribute::DownloadStamp => $this->isAdministeredBy($user, $transaction)
                || ($this->isWrittenBy($user, $transaction) && ($user->isGroupOrSuperAdmin() || $rights->grantsAccess())),
            TransactionAttribute::Cancel => $this->isAdministeredBy($user, $transaction)
                || ($this->isWrittenBy($user, $transaction) && ($user->isGroupOrSuperAdmin() || $rights->grantsTransmission())),
            TransactionAttribute::Close => $this->isAdministeredBy($user, $transaction)
                || ($this->isWrittenBy($user, $transaction) && ($user->isGroupOrSuperAdmin() || $rights->grantsCreation())),
            TransactionAttribute::ViewStatusOfOwnAuthority => $this->belongsToTheAuthorityOf($user, $transaction)
                || ! ($user->isGroupOrSuperAdmin() || $rights->grantsAccess()),
        };
    }

    private function canWrite(SecurityUser $user, TransactionScope $transaction): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        if (! $user->isGroupOrSuperAdmin() && ! $transaction->connectedUserRights->grantsAccess()) {
            return false;
        }
        if ($user->isAuthorityAdmin() && $this->belongsToTheAuthorityOf($user, $transaction)) {
            return true;
        }

        return $this->isWrittenBy($user, $transaction);
    }

    private function isAdministeredBy(SecurityUser $user, TransactionScope $transaction): bool
    {
        return $user->isAnyAdmin() && $this->belongsToTheAuthorityOf($user, $transaction);
    }

    private function belongsToTheAuthorityOf(SecurityUser $user, TransactionScope $transaction): bool
    {
        return $transaction->authorityId !== null && $transaction->authorityId === $user->getAuthorityId();
    }

    private function isWrittenBy(SecurityUser $user, TransactionScope $transaction): bool
    {
        return $transaction->authorId !== null && $transaction->authorId === $user->getId();
    }

    private function isWrittenByAColleagueOf(SecurityUser $user, TransactionScope $transaction): bool
    {
        return $transaction->authorId !== null && $this->colleagues->areColleagues($user->getId(), $transaction->authorId);
    }
}
