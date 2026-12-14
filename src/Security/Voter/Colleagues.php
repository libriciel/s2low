<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

interface Colleagues
{
    public function areColleagues(int $userId, int $otherUserId): bool;
}
