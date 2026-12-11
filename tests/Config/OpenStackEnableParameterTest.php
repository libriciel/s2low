<?php

declare(strict_types=1);

namespace S2low\Tests\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class OpenStackEnableParameterTest extends TestCase
{
    private const string ENV_NAME = 'OPENSTACK_ENABLE';

    private string|false $previousGetenv;
    private ?string $previousEnv;
    private ?string $previousServer;

    protected function setUp(): void
    {
        $this->previousGetenv = getenv(self::ENV_NAME);
        $this->previousEnv = $_ENV[self::ENV_NAME] ?? null;
        $this->previousServer = $_SERVER[self::ENV_NAME] ?? null;
    }

    protected function tearDown(): void
    {
        $this->removeEnv();
        if ($this->previousGetenv !== false) {
            putenv(self::ENV_NAME . '=' . $this->previousGetenv);
        }
        if ($this->previousEnv !== null) {
            $_ENV[self::ENV_NAME] = $this->previousEnv;
        }
        if ($this->previousServer !== null) {
            $_SERVER[self::ENV_NAME] = $this->previousServer;
        }
    }

    public function testIsDisabledWhenVariableIsAbsent(): void
    {
        $this->removeEnv();

        $this->assertSame(false, $this->resolveOpenStackEnable());
    }

    /**
     * @dataProvider variableValues
     */
    public function testFollowsVariableValue(string $variableValue, bool $expected): void
    {
        $this->removeEnv();
        putenv(self::ENV_NAME . '=' . $variableValue);
        $_ENV[self::ENV_NAME] = $variableValue;
        $_SERVER[self::ENV_NAME] = $variableValue;

        $this->assertSame($expected, $this->resolveOpenStackEnable());
    }

    public static function variableValues(): iterable
    {
        yield 'vide' => ['', false];
        yield 'false' => ['false', false];
        yield 'true' => ['true', true];
    }

    private function resolveOpenStackEnable(): mixed
    {
        $projectDir = dirname(__DIR__, 2);
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', $projectDir);
        $loader = new YamlFileLoader($container, new FileLocator($projectDir . '/config'));
        $loader->load('services.yaml');

        return $container->resolveEnvPlaceholders('%app.openstack_enable%', true);
    }

    private function removeEnv(): void
    {
        putenv(self::ENV_NAME);
        unset($_ENV[self::ENV_NAME], $_SERVER[self::ENV_NAME]);
    }
}
