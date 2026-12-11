<?php

namespace S2lowLegacy\Class;

class InitData
{
    public function __construct(
        public readonly int $userId,
        public readonly array $userInfo,
        public readonly array $authorityInfo,
        public readonly ?array $groupeInfo
    ) {
    }
}
