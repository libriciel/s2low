<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class LegacyDependencyTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string ALLOWLIST = __DIR__ . '/allowlists/src-files-depending-on-legacy.txt';
    private const string LEGACY_NAMESPACE = 'S2lowLegacy\\';

    public function testNoFileOfSrcDependsOnLegacyOutsideTheAllowlist(): void
    {
        $unexpectedFiles = array_diff($this->srcFilesDependingOnLegacy(), $this->allowlistedFiles());

        static::assertSame(
            [],
            array_values($unexpectedFiles),
            'Ces fichiers de src/ référencent ' . self::LEGACY_NAMESPACE . ' sans figurer dans ' . basename(self::ALLOWLIST)
            . ' : le nouveau code ne doit pas dépendre du code historique, et la liste ne peut que rétrécir.'
        );
    }

    public function testEveryAllowlistedFileStillDependsOnLegacy(): void
    {
        $staleEntries = array_diff($this->allowlistedFiles(), $this->srcFilesDependingOnLegacy());

        static::assertSame(
            [],
            array_values($staleEntries),
            'Ces fichiers ne référencent plus ' . self::LEGACY_NAMESPACE . ' : les retirer de ' . basename(self::ALLOWLIST) . '.'
        );
    }

    private function srcFilesDependingOnLegacy(): array
    {
        $files = [];
        foreach ((new Finder())->files()->in(self::PROJECT_DIR . '/src')->name('*.php') as $file) {
            if (str_contains($file->getContents(), self::LEGACY_NAMESPACE)) {
                $files[] = 'src/' . $file->getRelativePathname();
            }
        }
        sort($files);

        return $files;
    }

    private function allowlistedFiles(): array
    {
        $files = file(self::ALLOWLIST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertIsArray($files, 'Liste illisible : ' . self::ALLOWLIST);

        return $files;
    }
}
