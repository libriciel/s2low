<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class LegacyStaticAccessTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const array SCANNED_DIRECTORIES = [
        'bin', 'class', 'config', 'controller', 'cron', 'init', 'integration_tests', 'lib', 'model',
        'public', 'public.ssl', 'script', 'src', 'template', 'test', 'tests',
    ];

    public function testNoFileUsesObjectInstancierFactory(): void
    {
        $this->assertNoFileContains('ObjectInstancierFactory');
    }

    public function testNoFileUsesDatabasePool(): void
    {
        $this->assertNoFileContains('DatabasePool');
    }

    private function assertNoFileContains(string $removedAccess): void
    {
        $offendingFiles = [];
        foreach ($this->phpFiles() as $path => $contents) {
            if (str_contains($contents, $removedAccess)) {
                $offendingFiles[] = $path;
            }
        }

        static::assertSame(
            [],
            $offendingFiles,
            $removedAccess . ' a été supprimé : injecter la dépendance, ou passer par LegacyObjectsManager dans une page ou un script.'
        );
    }

    private function phpFiles(): iterable
    {
        $directories = array_map(
            static fn (string $directory): string => self::PROJECT_DIR . '/' . $directory,
            self::SCANNED_DIRECTORIES
        );
        foreach ((new Finder())->files()->in($directories)->name('*.php')->notName(basename(__FILE__))->sortByName() as $file) {
            yield substr($file->getPathname(), strlen(self::PROJECT_DIR) + 1) => $file->getContents();
        }
    }
}
