<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

enum AuthorityAttribute
{
    case Administer;
    case AccessHelios;
    case Own;
    case AdministerWithoutGrouplessRestriction;
    case AdministerActes;
}
