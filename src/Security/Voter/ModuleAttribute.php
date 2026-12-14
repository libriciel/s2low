<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

enum ModuleAttribute
{
    case Enter;
    case Access;
    case Edit;
    case Create;
    case Transmit;
    case AgentAccess;
    case AgentEdit;
    case AgentCreate;
    case AgentTransmit;
}
