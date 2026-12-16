<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final readonly class LogsRequestVoter implements VoterInterface
{
    public function vote(TokenInterface $token, mixed $subject, array $attributes): int
    {
        if (! in_array(LogsRequestAttribute::Download, $attributes, true)) {
            return self::ACCESS_ABSTAIN;
        }
        $user = $token->getUser();
        $isRequester = $user instanceof SecurityUser && is_int($subject) && $subject === $user->getId();

        return $isRequester ? self::ACCESS_GRANTED : self::ACCESS_DENIED;
    }
}
