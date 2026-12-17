<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use HeliosTransaction;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Finder\Finder;

final class HeliosTransactionReadsGuardTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string SINGLE_READER = 'src/Repository/HeliosTransactionRepository.php';
    private const string ALLOWLIST = __DIR__ . '/allowlists/helios-transaction-reads.txt';
    private const array PRODUCTION_DIRECTORIES = [
        'bin', 'class', 'config', 'controller', 'cron', 'init', 'lib', 'model', 'public', 'public.ssl', 'script', 'src', 'template',
    ];
    private const array READS = [
        'par-id' => '/(?:SELECT\s+[\w\s,.*()]+?|DELETE)\s+FROM\s+helios_transactions\s+WHERE\s+(?:helios_transactions\.)?id\s*=/i',
        'dernier-historique' => '/FROM\s+helios_transactions_workflow\b[^;]*?(?:ORDER\s+BY\s+(?:\w+\.)?date\s+DESC|MAX\s*\(\s*date\s*\))/is',
    ];

    public function testTheSingleReaderReadsATransactionByIdAndItsLatestHistory(): void
    {
        $contents = file_get_contents(self::PROJECT_DIR . '/' . self::SINGLE_READER);

        foreach (self::READS as $read => $pattern) {
            static::assertGreaterThan(0, preg_match_all($pattern, $contents), 'Lecture introuvable dans ' . self::SINGLE_READER . ' : ' . $read);
        }
    }

    public function testNoOtherProductionFileReadsATransactionBeyondTheAllowlist(): void
    {
        $unlisted = $this->withoutOneOfEach($this->readsOutsideTheSingleReader(), $this->allowedReads());

        static::assertSame(
            [],
            $unlisted,
            'Une transaction Helios se lit par id, et son dernier statut d\'historique, par ' . self::SINGLE_READER
            . ' : appeler HeliosTransactionRepository. La liste ' . basename(self::ALLOWLIST) . ' ne peut que rétrécir.'
        );
    }

    public function testEveryAllowlistedReadStillExists(): void
    {
        $obsolete = $this->withoutOneOfEach($this->allowedReads(), $this->readsOutsideTheSingleReader());

        static::assertSame([], $obsolete, 'Retirer de ' . basename(self::ALLOWLIST) . ' les lectures qui ont disparu.');
    }

    public function testHeliosTransactionDoesNotUseTheGenericInitOfDataObject(): void
    {
        $init = new ReflectionMethod(HeliosTransaction::class, 'init');
        $lines = file((string) $init->getFileName());
        static::assertNotFalse($lines);
        $body = implode('', array_slice($lines, $init->getStartLine() - 1, $init->getEndLine() - $init->getStartLine() + 1));

        static::assertSame(HeliosTransaction::class, $init->getDeclaringClass()->getName());
        static::assertSame(0, preg_match('/parent\s*::\s*init\s*\(/i', $body), 'HeliosTransaction::init() lit par HeliosTransactionRepository.');
    }

    private function readsOutsideTheSingleReader(): array
    {
        $reads = [];
        foreach ($this->productionPhpFiles() as $path => $contents) {
            if ($path === self::SINGLE_READER) {
                continue;
            }
            foreach (self::READS as $read => $pattern) {
                preg_match_all($pattern, $contents, $matches);
                foreach ($matches[0] as $match) {
                    $reads[] = $path . ' ' . $read . ' ' . preg_replace('/\s+/', ' ', $match);
                }
            }
        }
        sort($reads);

        return $reads;
    }

    private function withoutOneOfEach(array $reads, array $readsToRemove): array
    {
        foreach ($readsToRemove as $read) {
            $position = array_search($read, $reads, true);
            if ($position !== false) {
                unset($reads[$position]);
            }
        }

        return array_values($reads);
    }

    private function allowedReads(): array
    {
        $lines = file(self::ALLOWLIST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertNotFalse($lines, 'Liste illisible : ' . self::ALLOWLIST);
        sort($lines);

        return $lines;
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
