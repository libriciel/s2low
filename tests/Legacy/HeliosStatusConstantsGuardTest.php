<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionClassConstant;
use S2lowLegacy\Class\helios\HeliosStatusSQL;
use S2lowLegacy\Model\HeliosTransactionsSQL;
use Symfony\Component\Finder\Finder;

final class HeliosStatusConstantsGuardTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string ALLOWLIST = __DIR__ . '/allowlists/helios-status-literals.txt';
    private const array PRODUCTION_DIRECTORIES = [
        'bin', 'class', 'config', 'controller', 'cron', 'init', 'lib', 'model', 'public', 'public.ssl', 'script', 'src', 'template',
    ];
    private const array TEST_DIRECTORIES = ['integration_tests', 'test', 'tests'];
    private const array FORMER_STATUS_CONSTANT_HOLDERS = ['HeliosTransactionsSQL', 'HeliosStatusSQL'];
    private const array NON_STATUS_CONSTANTS = ['MAX_ID', 'AUTHORITY_ID'];
    private const array STATUS_LITERAL_PATTERNS = [
        'updateStatus' => '/updateStatus\(\s*[^,;]+,\s*-?\d+\s*,/',
        'sql-comparaison' => '/\b(last_)?status_id\s*(=|<>|!=)\s*-?\d+/i',
        'sql-in' => '/\b(last_)?status_id\s+(NOT\s+)?IN\s*\(\s*-?\d/i',
        'in_array' => '/in_array\(\s*[^,;]*status[^,;]*,\s*(array\(|\[)\s*-?\d+(\s*,\s*-?\d+)+\s*(\)|\])/i',
    ];

    public function testTheFormerHoldersDeclareNoStatusConstant(): void
    {
        static::assertSame(
            self::NON_STATUS_CONSTANTS,
            array_keys((new ReflectionClass(HeliosTransactionsSQL::class))->getConstants(ReflectionClassConstant::IS_PUBLIC))
        );
        static::assertSame([], (new ReflectionClass(HeliosStatusSQL::class))->getConstants());
    }

    public function testNoFileReadsAStatusConstantOutsideTheEnum(): void
    {
        $offendingReads = [];
        $directories = [...self::PRODUCTION_DIRECTORIES, ...self::TEST_DIRECTORIES];
        foreach ($this->phpFiles($directories) as $path => $contents) {
            foreach ($this->formerStatusConstantReads($contents) as $read) {
                $offendingReads[] = $path . ' ' . $read;
            }
        }

        static::assertSame(
            [],
            $offendingReads,
            'Les statuts Helios ne sont définis que par S2low\Enum\HeliosStatus : lire HeliosStatus::X->value.'
        );
    }

    public function testNoHeliosFileWritesAStatusLiteralBeyondTheAllowlist(): void
    {
        $allowedLiterals = $this->allowedLiterals();
        $unexpectedLiterals = [];
        foreach ($this->statusLiterals() as $literal => $count) {
            if ($count > ($allowedLiterals[$literal] ?? 0)) {
                $unexpectedLiterals[] = $literal . ' ' . $count;
            }
        }

        static::assertSame(
            [],
            $unexpectedLiterals,
            'Ces statuts Helios écrits en entier dépassent ' . basename(self::ALLOWLIST)
            . ' : utiliser S2low\Enum\HeliosStatus, et la liste ne peut que rétrécir.'
        );
    }

    public function testEveryAllowlistedLiteralStillExists(): void
    {
        $actualLiterals = $this->statusLiterals();
        $staleEntries = [];
        foreach ($this->allowedLiterals() as $literal => $count) {
            if (($actualLiterals[$literal] ?? 0) < $count) {
                $staleEntries[] = $literal . ' ' . $count;
            }
        }

        static::assertSame(
            [],
            $staleEntries,
            'Ces entrées de ' . basename(self::ALLOWLIST) . ' comptent plus de statuts en dur qu\'il n\'en reste : les décompter ou les retirer.'
        );
    }

    private function formerStatusConstantReads(string $contents): array
    {
        $tokens = array_values(array_filter(
            token_get_all($contents),
            static fn (array|string $token): bool => ! is_array($token) || ! in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
        ));
        $reads = [];
        for ($index = 0; $index < count($tokens) - 3; $index++) {
            [$holder, $operator, $name, $next] = array_slice($tokens, $index, 4);
            if (
                $this->isFormerStatusConstantHolder($holder)
                && is_array($operator) && $operator[0] === T_DOUBLE_COLON
                && is_array($name) && $name[0] === T_STRING && ! in_array($name[1], self::NON_STATUS_CONSTANTS, true)
                && $next !== '('
            ) {
                $reads[] = $this->shortName($holder[1]) . '::' . $name[1];
            }
        }

        return $reads;
    }

    private function isFormerStatusConstantHolder(array|string $token): bool
    {
        return is_array($token)
            && in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
            && in_array($this->shortName($token[1]), self::FORMER_STATUS_CONSTANT_HOLDERS, true);
    }

    private function shortName(string $name): string
    {
        $position = strrpos($name, '\\');

        return $position === false ? $name : substr($name, $position + 1);
    }

    private function statusLiterals(): array
    {
        $literals = [];
        foreach ($this->phpFiles(self::PRODUCTION_DIRECTORIES) as $path => $contents) {
            if (stripos($path, 'helios') === false) {
                continue;
            }
            foreach (self::STATUS_LITERAL_PATTERNS as $kind => $pattern) {
                $count = preg_match_all($pattern, $contents);
                static::assertNotFalse($count, 'Motif invalide : ' . $pattern);
                if ($count > 0) {
                    $literals[$path . ' ' . $kind] = $count;
                }
            }
        }
        ksort($literals);

        return $literals;
    }

    private function phpFiles(array $directories): iterable
    {
        $absoluteDirectories = array_map(
            static fn (string $directory): string => self::PROJECT_DIR . '/' . $directory,
            $directories
        );
        foreach ((new Finder())->files()->in($absoluteDirectories)->name('*.php')->sortByName() as $file) {
            yield substr($file->getPathname(), strlen(self::PROJECT_DIR) + 1) => $file->getContents();
        }
    }

    private function allowedLiterals(): array
    {
        $lines = file(self::ALLOWLIST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertIsArray($lines, 'Liste illisible : ' . self::ALLOWLIST);
        $allowedLiterals = [];
        foreach ($lines as $line) {
            static::assertSame(1, preg_match('/^(\S+ \S+) (\d+)$/', $line, $matches), 'Ligne mal formée dans ' . basename(self::ALLOWLIST) . ' : ' . $line);
            $allowedLiterals[$matches[1]] = (int)$matches[2];
        }

        return $allowedLiterals;
    }
}
