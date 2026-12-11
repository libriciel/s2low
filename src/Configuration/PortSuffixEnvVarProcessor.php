<?php

declare(strict_types=1);

namespace S2low\Configuration;

use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

final class PortSuffixEnvVarProcessor implements EnvVarProcessorInterface
{
    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        $port = (string) $getEnv($name);

        return $port === '' ? '' : ':' . $port;
    }

    public static function getProvidedTypes(): array
    {
        return ['port_suffix' => 'string'];
    }
}
