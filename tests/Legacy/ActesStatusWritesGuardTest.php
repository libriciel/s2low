<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class ActesStatusWritesGuardTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string SINGLE_WRITER = 'src/Services/Actes/ActesStatusChange.php';
    private const array PRODUCTION_DIRECTORIES = [
        'bin', 'class', 'config', 'controller', 'cron', 'init', 'lib', 'model', 'public', 'public.ssl', 'script', 'src', 'template',
    ];
    private const array WRITES_OF_THE_SINGLE_WRITER = [
        'historique' => '/\binsert\s+into\s+actes_transactions_workflow\b/i',
        'flux-retour' => '/\bupdate\s+actes_transactions_workflow\b/i',
        'statut-courant' => '/\bupdate\s+actes_transactions\s+set\b[^;]*?\blast_status_id\s*=/is',
    ];
    private const array FORBIDDEN_WRITES = [
        'creation-avec-statut' => '/\binsert\s+into\s+actes_transactions\s*\([^)]*\blast_status_id\b/is',
        'objet-statut-courant' => '/->set\(\s*[\'"]last_status_id[\'"]/i',
    ];
    private const array ALLOWED_WRITES = [
        'class/actes/ActesTransactionsSQL.php creation-avec-statut'
            => 'create() insère une transaction avec un statut sans historique ; seul l\'outillage de test l\'appelle (ActesCreator).',
    ];

    public function testTheSingleWriterWritesTheHistoryTheFluxRetourAndTheCurrentStatus(): void
    {
        $contents = file_get_contents(self::PROJECT_DIR . '/' . self::SINGLE_WRITER);

        foreach (self::WRITES_OF_THE_SINGLE_WRITER as $write => $pattern) {
            static::assertSame(1, preg_match($pattern, $contents), 'Écriture introuvable dans ' . self::SINGLE_WRITER . ' : ' . $write);
        }
    }

    public function testTheCreationPatternSeesACreationWithAStatus(): void
    {
        $creation = '"INSERT INTO actes_transactions(envelope_id,last_status_id,user_id) VALUES (?,?,?)"';

        static::assertSame(1, preg_match(self::FORBIDDEN_WRITES['creation-avec-statut'], $creation));
    }

    public function testNoOtherProductionFileWritesAnActesStatus(): void
    {
        static::assertSame(
            [],
            array_values(array_diff($this->offendingWrites(), array_keys(self::ALLOWED_WRITES))),
            'Un statut Actes ne s\'écrit que par ' . self::SINGLE_WRITER
            . ' (historique, flux retour et statut courant dans une même transaction) : appeler ActesStatusChange.'
        );
    }

    public function testEveryAllowedWriteStillExists(): void
    {
        static::assertSame(
            [],
            array_values(array_diff(array_keys(self::ALLOWED_WRITES), $this->offendingWrites())),
            'Écriture autorisée devenue introuvable : retirer la ligne de ALLOWED_WRITES.'
        );
    }

    private function offendingWrites(): array
    {
        $offendingWrites = [];
        foreach ($this->productionPhpFiles() as $path => $contents) {
            foreach ($this->writesOf($path) as $write => $pattern) {
                if (preg_match($pattern, $contents) === 1) {
                    $offendingWrites[] = $path . ' ' . $write;
                }
            }
        }

        return $offendingWrites;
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
