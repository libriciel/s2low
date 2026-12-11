<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

enum ScenarioKind: string
{
    case Nominal = 'nominal';
    case Refusal = 'refus';
}
