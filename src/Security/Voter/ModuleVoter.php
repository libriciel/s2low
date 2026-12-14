<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class ModuleVoter implements VoterInterface
{
    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        $vote = self::ACCESS_ABSTAIN;
        foreach ($attributes as $attribute) {
            if (! $attribute instanceof ModuleAttribute) {
                continue;
            }
            if ($this->isGranted($token->getUser(), $subject, $attribute)) {
                return self::ACCESS_GRANTED;
            }
            $vote = self::ACCESS_DENIED;
        }

        return $vote;
    }

    private function isGranted(mixed $user, mixed $rights, ModuleAttribute $attribute): bool
    {
        if (! $user instanceof SecurityUser || ! $rights instanceof ModuleRights || ! $rights->isModuleActive) {
            return false;
        }
        $isGroupOrSuperAdmin = $user->isGroupOrSuperAdmin();

        return match ($attribute) {
            ModuleAttribute::Enter => $rights->isAccountActive && ($isGroupOrSuperAdmin || $rights->grantsEntry()),
            ModuleAttribute::Access => $isGroupOrSuperAdmin || $rights->grantsAccess(),
            ModuleAttribute::Edit => $isGroupOrSuperAdmin || $rights->grantsEdition(),
            ModuleAttribute::Create => $isGroupOrSuperAdmin || $rights->grantsCreation(),
            ModuleAttribute::Transmit => $isGroupOrSuperAdmin || $rights->grantsTransmission(),
            ModuleAttribute::AgentAccess => ! $isGroupOrSuperAdmin && $rights->grantsAccess(),
            ModuleAttribute::AgentEdit => ! $isGroupOrSuperAdmin && $rights->grantsEdition(),
            ModuleAttribute::AgentCreate => ! $isGroupOrSuperAdmin && $rights->grantsCreation(),
            ModuleAttribute::AgentTransmit => ! $isGroupOrSuperAdmin && $rights->grantsTransmission(),
        };
    }
}
