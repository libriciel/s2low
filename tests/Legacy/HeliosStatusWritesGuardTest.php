<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class HeliosStatusWritesGuardTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string SINGLE_WRITER = 'src/Services/Helios/HeliosStatusChange.php';
    private const array PRODUCTION_DIRECTORIES = [
        'bin', 'class', 'config', 'controller', 'cron', 'init', 'lib', 'model', 'public', 'public.ssl', 'script', 'src', 'template',
    ];
    private const array WRITES_OF_THE_SINGLE_WRITER = [
        'historique' => '/\binsert\s+into\s+helios_transactions_workflow\b/i',
        'statut-courant' => '/\bupdate\s+helios_transactions\s+set\b[^;]*?\blast_status_id\s*=/is',
    ];
    private const array FORBIDDEN_WRITES = [
        'objet-historique' => '/\bnew\s+\\\\?HeliosTransactionWorkflow\s*\(/i',
        'objet-statut-courant' => '/->set\(\s*[\'"]last_status_id[\'"]/i',
    ];

    public function testTheSingleWriterWritesTheHistoryAndTheCurrentStatus(): void
    {
        $contents = file_get_contents(self::PROJECT_DIR . '/' . self::SINGLE_WRITER);

        foreach (self::WRITES_OF_THE_SINGLE_WRITER as $write => $pattern) {
            static::assertSame(1, preg_match($pattern, $contents), 'Écriture introuvable dans ' . self::SINGLE_WRITER . ' : ' . $write);
        }
    }

    public function testNoOtherProductionFileWritesAHeliosStatus(): void
    {
        $offendingWrites = [];
        foreach ($this->productionPhpFiles() as $path => $contents) {
            foreach ($this->writesOf($path) as $write => $pattern) {
                if (preg_match($pattern, $contents) === 1) {
                    $offendingWrites[] = $path . ' ' . $write;
                }
            }
        }

        static::assertSame(
            [],
            $offendingWrites,
            'Un statut Helios ne s\'écrit que par ' . self::SINGLE_WRITER
            . ' (historique et statut courant dans une même transaction) : appeler HeliosStatusChange.'
        );
    }

    private function writesOf(string $path): array
    {
        if ($path === self::SINGLE_WRITER) {
            return self::FORBIDDEN_WRITES;
        }

        return [...self::WRITES_OF_THE_SINGLE_WRITER, ...self::FORBIDDEN_WRITES];
    }

    private function productionPhpFiles(): iterable
    {
        $absoluteDirectories = array_map(
            static fn (string $directory): string => self::PROJECT_DIR . '/' . $directory,
            self::PRODUCTION_DIRECTORIES
        );
        foreach ((new Finder())->files()->in($absoluteDirectories)->name('*.php')->sortByName() as $file) {
            yield substr($file->getPathname(), strlen(self::PROJECT_DIR) + 1) => $file->getContents();
        }
    }
}
