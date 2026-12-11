<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use IntegrationTests\GoldenMaster\ScenarioCatalog;
use IntegrationTests\GoldenMaster\ScenarioKind;
use PHPUnit\Framework\TestCase;
use S2low\Legacy\LegacyClassLoader;
use S2low\Legacy\LegacyRouteLoader;
use Symfony\Component\Finder\Finder;

final class LegacyPagesInventoryTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string LEGACY_SSL_PATH = 'public.ssl';
    private const string SERVED_PAGES = self::PROJECT_DIR . '/config/legacy/pages.yaml';
    private const string CHARACTERIZATION_TESTS_DIR = self::PROJECT_DIR . '/integration_tests/Characterization';
    private const string ALLOWLIST = __DIR__ . '/allowlists/pages-without-characterization-test.txt';

    public function testEveryServedPageHasACharacterizationTestOrIsAllowlisted(): void
    {
        $unexpectedPages = array_diff($this->servedPagesWithoutCharacterizationTest(), $this->allowlistedPages());

        static::assertSame(
            [],
            array_values($unexpectedPages),
            'Ces pages sont servies sans test de caractérisation : leur écrire au moins un scénario nominal et un scénario de '
            . 'refus dans integration_tests/GoldenMaster/scenarios/, la liste ' . basename(self::ALLOWLIST)
            . ' ne pouvant que rétrécir.'
        );
    }

    public function testEveryPageWithGoldenMasterScenariosHasANominalAndARefusalScenario(): void
    {
        $incompletePages = [];
        foreach ((new ScenarioCatalog())->kindsByPage() as $page => $kinds) {
            foreach (ScenarioKind::cases() as $requiredKind) {
                if (!in_array($requiredKind, $kinds, true)) {
                    $incompletePages[] = "$page : aucun scénario « $requiredKind->value »";
                }
            }
        }

        static::assertSame([], $incompletePages);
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
        $pagesWithGoldenMaster = array_keys((new ScenarioCatalog())->kindsByPage());

        return array_values(array_filter(
            $this->servedPages(),
            static fn(string $page): bool => !str_contains($characterizationTests, "'/$page'")
                && !in_array($page, $pagesWithGoldenMaster, true)
        ));
    }

    private function servedPages(): array
    {
        $routes = (new LegacyRouteLoader(self::PROJECT_DIR, self::LEGACY_SSL_PATH, self::SERVED_PAGES, new LegacyClassLoader()))->load(null);

        $pages = [];
        foreach ($routes as $route) {
            $routedFile = $route->getDefault('requestPath');
            $pages[$routedFile] = $routedFile;
        }
        sort($pages);

        return $pages;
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
