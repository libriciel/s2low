<?php

declare(strict_types=1);

namespace S2low\Enum;

enum AuthorityStatus: int
{
    case Disabled = 0;
    case Enabled = 1;
}
