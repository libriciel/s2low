<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Enum\UserRole;

final readonly class ArchiveSendingRule
{
    public function allows(ArchiveRequester $requester, TransactionToArchive $transaction): bool
    {
        if ($transaction->isAuthoredBy($requester->id)) {
            return true;
        }
        if ($requester->role === UserRole::SuperAdministrateur) {
            return true;
        }

        return $requester->role === UserRole::AdministrateurCollectivite
            && $requester->authorityId !== null
            && $requester->authorityId === $transaction->authorityId;
    }
}
