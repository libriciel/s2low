<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use S2low\Legacy\LegacyClassLoader;
use S2low\Legacy\LegacyRouteLoader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class LegacyPageRoutesTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string LEGACY_SSL_PATH = 'public.ssl';
    private const string SERVED_PAGES = self::PROJECT_DIR . '/config/legacy/pages.yaml';
    private const string EXPECTED_ROUTES = __DIR__ . '/fixtures/legacy-page-routes.jsonl';
    private const string FILES_NOT_SERVED = __DIR__ . '/allowlists/public-files-not-served.txt';

    public function testServedRoutesAreExactlyThoseThePagesHadWhenEveryPublicFileWasRouted(): void
    {
        static::assertSame(
            $this->linesOf(self::EXPECTED_ROUTES),
            $this->describedRoutes(),
            'Les routes des pages legacy ont changé : nom, chemin, variantes et cible sont figés par '
            . basename(self::EXPECTED_ROUTES) . '.'
        );
    }

    public function testFilesThatAreNotPagesHaveNoRoute(): void
    {
        $routedFiles = [];
        foreach ($this->legacyRoutes() as $route) {
            $routedFiles[] = $route->getDefault('requestPath');
        }

        static::assertSame(
            [],
            array_values(array_intersect($this->linesOf(self::FILES_NOT_SERVED), $routedFiles)),
            'Ces fichiers ne sont pas des pages et ne doivent pas être servis.'
        );
    }

    private function describedRoutes(): array
    {
        $describedRoutes = [];
        foreach ($this->legacyRoutes() as $name => $route) {
            $describedRoutes[] = $this->describe($name, $route);
        }
        sort($describedRoutes);

        return $describedRoutes;
    }

    private function describe(string $name, Route $route): string
    {
        return json_encode(
            [
                'name' => $name,
                'path' => $route->getPath(),
                'defaults' => array_map($this->relativeToLegacyDirectory(...), $route->getDefaults()),
                'requirements' => $route->getRequirements(),
                'methods' => $route->getMethods(),
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        );
    }

    private function relativeToLegacyDirectory(string $default): string
    {
        $legacyDirectory = self::PROJECT_DIR . '/' . self::LEGACY_SSL_PATH . '/';

        return str_starts_with($default, $legacyDirectory) ? substr($default, strlen($legacyDirectory)) : $default;
    }

    private function legacyRoutes(): RouteCollection
    {
        return (new LegacyRouteLoader(self::PROJECT_DIR, self::LEGACY_SSL_PATH, self::SERVED_PAGES, new LegacyClassLoader()))->load(null);
    }

    private function linesOf(string $file): array
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertIsArray($lines, 'Liste illisible : ' . $file);

        return $lines;
    }
}
