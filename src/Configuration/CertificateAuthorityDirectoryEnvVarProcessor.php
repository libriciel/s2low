<?php

declare(strict_types=1);

namespace S2low\Configuration;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

final class CertificateAuthorityDirectoryEnvVarProcessor implements EnvVarProcessorInterface
{
    public function __construct(
        #[Autowire('%app.path_to_rgs_valid_ca%')]
        private readonly string $validCaDirectory,
        #[Autowire('%app.path_to_rgs_valid_cargs%')]
        private readonly string $rgsOnlyValidCaDirectory,
    ) {
    }

    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        return $getEnv($name) ? $this->rgsOnlyValidCaDirectory : $this->validCaDirectory;
    }

    public static function getProvidedTypes(): array
    {
        return ['validca_directory' => 'string'];
    }
}
