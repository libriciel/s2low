<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class LegacyObjectsManagerCallersTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string ALLOWLIST = __DIR__ . '/allowlists/classes-calling-legacy-objects-manager.txt';
    private const string STATIC_ACCESS = 'LegacyObjectsManager';
    private const string TYPE_DECLARATION = '/^\s*(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+\w+/m';
    private const array SCANNED_DIRECTORIES = ['bin', 'class', 'config', 'controller', 'init', 'lib', 'model', 'public', 'public.ssl', 'src', 'template'];
    private const array FILES_FEEDING_THE_STATIC_ACCESS = ['class/LegacyObjectsManager.php', 'src/Kernel.php'];

    public function testNoClassCallsLegacyObjectsManagerOutsideTheAllowlist(): void
    {
        $unexpectedFiles = array_diff($this->classFilesCallingLegacyObjectsManager(), $this->allowlistedFiles());

        static::assertSame(
            [],
            array_values($unexpectedFiles),
            'Ces classes appellent ' . self::STATIC_ACCESS . ' sans figurer dans ' . basename(self::ALLOWLIST)
            . ' : une classe reçoit ses dépendances par son constructeur, et la liste ne peut que rétrécir.'
        );
    }

    public function testEveryAllowlistedClassStillCallsLegacyObjectsManager(): void
    {
        $staleEntries = array_diff($this->allowlistedFiles(), $this->classFilesCallingLegacyObjectsManager());

        static::assertSame(
            [],
            array_values($staleEntries),
            'Ces classes n\'appellent plus ' . self::STATIC_ACCESS . ' : les retirer de ' . basename(self::ALLOWLIST) . '.'
        );
    }

    private function classFilesCallingLegacyObjectsManager(): array
    {
        $directories = array_map(
            static fn (string $directory): string => self::PROJECT_DIR . '/' . $directory,
            self::SCANNED_DIRECTORIES
        );
        $files = [];
        foreach ((new Finder())->files()->in($directories)->name('*.php') as $file) {
            $path = substr($file->getPathname(), strlen(self::PROJECT_DIR) + 1);
            $contents = $file->getContents();
            if (
                ! in_array($path, self::FILES_FEEDING_THE_STATIC_ACCESS, true)
                && str_contains($contents, self::STATIC_ACCESS)
                && preg_match(self::TYPE_DECLARATION, $contents) === 1
            ) {
                $files[] = $path;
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
