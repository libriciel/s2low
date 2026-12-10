<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use S2low\Legacy\LegacyClassLoader;
use S2low\Legacy\LegacyRouteLoader;
use Symfony\Component\Finder\Finder;

final class LegacyPagesInventoryTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string LEGACY_SSL_PATH = 'public.ssl';
    private const string CHARACTERIZATION_TESTS_DIR = self::PROJECT_DIR . '/integration_tests/Characterization';
    private const string ALLOWLIST = __DIR__ . '/allowlists/pages-without-characterization-test.txt';
    private const array DIRECTORIES_OF_ROUTED_FILES_THAT_ARE_NOT_PAGES = [
        'custom/templates/',
        'modules/actes/class/',
        'modules/helios/class/',
        'modules/mail/controller/',
        'modules/mail/lib/',
        'modules/mail/template/',
    ];

    public function testEveryServedPageHasACharacterizationTestOrIsAllowlisted(): void
    {
        $unexpectedPages = array_diff($this->servedPagesWithoutCharacterizationTest(), $this->allowlistedPages());

        static::assertSame(
            [],
            array_values($unexpectedPages),
            'Ces pages sont servies sans test de caractérisation : leur écrire un cas nominal et un cas de refus dans '
            . 'integration_tests/Characterization/, la liste ' . basename(self::ALLOWLIST) . ' ne pouvant que rétrécir.'
        );
    }

    public function testEveryAllowlistedPageIsStillServedWithoutCharacterizationTest(): void
    {
        $staleEntries = array_diff($this->allowlistedPages(), $this->servedPagesWithoutCharacterizationTest());

        static::assertSame(
            [],
            array_values($staleEntries),
            'Ces pages sont désormais caractérisées ou ne sont plus servies : les retirer de ' . basename(self::ALLOWLIST) . '.'
        );
    }

    private function servedPagesWithoutCharacterizationTest(): array
    {
        $characterizationTests = $this->contentOfCharacterizationTests();

        return array_values(array_filter(
            $this->servedPages(),
            static fn(string $page): bool => !str_contains($characterizationTests, "'/$page'")
        ));
    }

    private function servedPages(): array
    {
        $routes = (new LegacyRouteLoader(self::PROJECT_DIR, self::LEGACY_SSL_PATH, new LegacyClassLoader()))->load(null);

        $pages = [];
        foreach ($routes as $route) {
            $routedFile = $route->getDefault('requestPath');
            if ($this->isPage($routedFile)) {
                $pages[$routedFile] = $routedFile;
            }
        }
        sort($pages);

        return $pages;
    }

    private function isPage(string $routedFile): bool
    {
        foreach (self::DIRECTORIES_OF_ROUTED_FILES_THAT_ARE_NOT_PAGES as $directory) {
            if (str_starts_with($routedFile, $directory)) {
                return false;
            }
        }

        return true;
    }

    private function contentOfCharacterizationTests(): string
    {
        $content = '';
        foreach ((new Finder())->files()->in(self::CHARACTERIZATION_TESTS_DIR)->name('*Test.php') as $file) {
            $content .= $file->getContents();
        }

        return $content;
    }

    private function allowlistedPages(): array
    {
        $pages = file(self::ALLOWLIST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertIsArray($pages, 'Liste illisible : ' . self::ALLOWLIST);

        return $pages;
    }
}
