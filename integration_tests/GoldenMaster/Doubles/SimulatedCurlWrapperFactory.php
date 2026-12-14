<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster\Doubles;

use S2lowLegacy\Class\CurlWrapper;
use S2lowLegacy\Class\CurlWrapperFactory;

final class SimulatedCurlWrapperFactory extends CurlWrapperFactory
{
    public function __construct(private readonly SimulatedHttpServer $server)
    {
    }

    public function getNewInstance(): CurlWrapper
    {
        return new SimulatedCurlWrapper($this->server);
    }
}
