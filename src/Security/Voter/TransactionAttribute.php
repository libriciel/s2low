<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

enum TransactionAttribute
{
    case View;
    case Write;
    case ViewAsAuthorOrAuthorityStaff;
    case DownloadStamp;
    case Cancel;
    case Close;
    case ViewStatusOfOwnAuthority;
}
