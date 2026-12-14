<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

enum AdministrationAttribute
{
    case AnyAdmin;
    case SuperAdmin;
    case GroupOrSuperAdmin;
    case AuthorityAdmin;
    case Archivist;
}
