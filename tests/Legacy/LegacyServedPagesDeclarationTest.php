<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

final class LegacyServedPagesDeclarationTest extends TestCase
{
    private const string LEGACY_SSL_DIR = __DIR__ . '/../../public.ssl';
    private const string SERVED_PAGES = __DIR__ . '/../../config/legacy/pages.yaml';
    private const string FILES_NOT_SERVED = __DIR__ . '/allowlists/public-files-not-served.txt';

    public function testEveryPublicPhpFileIsEitherAServedPageOrDeliberatelyNotServed(): void
    {
        $undeclaredFiles = array_diff($this->publicPhpFiles(), $this->servedPages(), $this->filesNotServed());

        static::assertSame(
            [],
            array_values($undeclaredFiles),
            'Ces fichiers de public.ssl ne sont déclarés nulle part : les ajouter à config/legacy/pages.yaml si ce sont '
            . 'des pages à servir, sinon à ' . basename(self::FILES_NOT_SERVED) . '.'
        );
    }

    public function testNoFileIsBothServedAndNotServed(): void
    {
        static::assertSame([], array_values(array_intersect($this->servedPages(), $this->filesNotServed())));
    }

    public function testEveryServedPageExists(): void
    {
        static::assertSame([], array_values(array_diff($this->servedPages(), $this->publicPhpFiles())));
    }

    public function testEveryFileNotServedExists(): void
    {
        static::assertSame(
            [],
            array_values(array_diff($this->filesNotServed(), $this->publicPhpFiles())),
            'Ces fichiers n\'existent plus : les retirer de ' . basename(self::FILES_NOT_SERVED) . '.'
        );
    }

    public function testNoFileIsDeclaredTwice(): void
    {
        static::assertSame(array_unique($this->servedPages()), $this->servedPages());
        static::assertSame(array_unique($this->filesNotServed()), $this->filesNotServed());
    }

    private function publicPhpFiles(): array
    {
        $files = [];
        foreach ((new Finder())->files()->in(self::LEGACY_SSL_DIR)->name('*.php') as $file) {
            $files[] = $file->getRelativePathname();
        }
        sort($files);

        return $files;
    }

    private function servedPages(): array
    {
        return Yaml::parseFile(self::SERVED_PAGES);
    }

    private function filesNotServed(): array
    {
        $files = file(self::FILES_NOT_SERVED, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertIsArray($files, 'Liste illisible : ' . self::FILES_NOT_SERVED);

        return $files;
    }
}
