<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class ActesStatusLiteralsTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string ALLOWLIST = __DIR__ . '/allowlists/actes-status-literals.txt';
    private const array PRODUCTION_DIRECTORIES = [
        'bin', 'class', 'config', 'controller', 'cron', 'init', 'lib', 'model', 'public', 'public.ssl', 'script', 'src', 'template',
    ];
    private const array TEST_DIRECTORIES = ['integration_tests', 'test', 'tests'];
    private const array STATUS_ARGUMENT_POSITION_BY_WRITER = [
        'updateStatus' => 2,
        'updateStatusAndLog' => 2,
        'setNewStatus' => 1,
    ];
    private const array CALL_OPERATORS = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON];
    private const array IGNORED_TOKENS = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    public function testNoFileReadsAStatusConstantOfActesStatusSql(): void
    {
        $readers = [];
        foreach ($this->filesIn([...self::PRODUCTION_DIRECTORIES, ...self::TEST_DIRECTORIES]) as $path => $contents) {
            if ($this->readsActesStatusSqlStatusConstant($this->significantTokens($contents))) {
                $readers[] = $path;
            }
        }

        static::assertSame(
            [],
            $readers,
            'Ces fichiers lisent une constante ActesStatusSQL::STATUS_* : la seule liste des statuts Actes est l\'enum S2low\Enum\ActesStatus.'
        );
    }

    public function testNoActesFileWritesALiteralStatusBeyondTheAllowlist(): void
    {
        $allowedWrites = $this->allowedWrites();
        $unexpectedWrites = [];
        foreach ($this->literalStatusWrites() as $path => $count) {
            if ($count > ($allowedWrites[$path] ?? 0)) {
                $unexpectedWrites[] = $path . ' ' . $count;
            }
        }

        static::assertSame(
            [],
            $unexpectedWrites,
            'Ces fichiers Actes écrivent un statut en entier ou en chaîne au-delà de ' . basename(self::ALLOWLIST)
            . ' : passer ActesStatus::<CAS>->value, la liste ne peut que rétrécir.'
        );
    }

    public function testEveryAllowlistedLiteralStatusWriteStillExists(): void
    {
        $actualWrites = $this->literalStatusWrites();
        $staleEntries = [];
        foreach ($this->allowedWrites() as $path => $count) {
            if (($actualWrites[$path] ?? 0) < $count) {
                $staleEntries[] = $path . ' ' . $count;
            }
        }

        static::assertSame(
            [],
            $staleEntries,
            'Ces entrées de ' . basename(self::ALLOWLIST) . ' comptent plus d\'écritures qu\'il n\'en reste : les décompter ou les retirer.'
        );
    }

    private function readsActesStatusSqlStatusConstant(array $tokens): bool
    {
        for ($index = 0; $index < count($tokens) - 2; $index++) {
            [$class, $operator, $constant] = [$tokens[$index], $tokens[$index + 1], $tokens[$index + 2]];
            if (
                is_array($class) && str_ends_with($class[1], 'ActesStatusSQL')
                && is_array($operator) && $operator[0] === T_DOUBLE_COLON
                && is_array($constant) && $constant[0] === T_STRING && str_starts_with($constant[1], 'STATUS_')
            ) {
                return true;
            }
        }

        return false;
    }

    private function literalStatusWrites(): array
    {
        $writes = [];
        foreach ($this->filesIn(self::PRODUCTION_DIRECTORIES) as $path => $contents) {
            if (stripos($path, 'actes') === false) {
                continue;
            }
            $count = $this->countLiteralStatusWrites($this->significantTokens($contents));
            if ($count > 0) {
                $writes[$path] = $count;
            }
        }

        return $writes;
    }

    private function countLiteralStatusWrites(array $tokens): int
    {
        $count = 0;
        for ($index = 0; $index < count($tokens) - 2; $index++) {
            [$operator, $name, $openingParenthesis] = [$tokens[$index], $tokens[$index + 1], $tokens[$index + 2]];
            if (
                is_array($operator) && in_array($operator[0], self::CALL_OPERATORS, true)
                && is_array($name) && $name[0] === T_STRING && isset(self::STATUS_ARGUMENT_POSITION_BY_WRITER[$name[1]])
                && $openingParenthesis === '('
            ) {
                $argument = $this->argumentTokens($tokens, $index + 3, self::STATUS_ARGUMENT_POSITION_BY_WRITER[$name[1]]);
                if ($this->isLiteralStatus($argument)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function argumentTokens(array $tokens, int $firstIndex, int $position): array
    {
        $depth = 0;
        $currentPosition = 1;
        $argument = [];
        for ($index = $firstIndex; $index < count($tokens); $index++) {
            $token = $tokens[$index];
            if (in_array($token, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($token, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    break;
                }
                $depth--;
            } elseif ($token === ',' && $depth === 0) {
                $currentPosition++;
                continue;
            }
            if ($currentPosition === $position) {
                $argument[] = $token;
            } elseif ($currentPosition > $position) {
                break;
            }
        }

        return $argument;
    }

    private function isLiteralStatus(array $argument): bool
    {
        if (isset($argument[0]) && $argument[0] === '-') {
            array_shift($argument);
        }
        if (count($argument) !== 1 || ! is_array($argument[0])) {
            return false;
        }
        [$type, $text] = $argument[0];

        return $type === T_LNUMBER
            || ($type === T_CONSTANT_ENCAPSED_STRING && preg_match('/^["\']-?\d+["\']$/', $text) === 1);
    }

    private function significantTokens(string $contents): array
    {
        return array_values(array_filter(
            token_get_all($contents),
            static fn (array|string $token): bool => ! is_array($token) || ! in_array($token[0], self::IGNORED_TOKENS, true)
        ));
    }

    private function filesIn(array $directories): iterable
    {
        $absoluteDirectories = array_map(
            static fn (string $directory): string => self::PROJECT_DIR . '/' . $directory,
            $directories
        );
        foreach ((new Finder())->files()->in($absoluteDirectories)->name('*.php')->sortByName() as $file) {
            yield substr($file->getPathname(), strlen(self::PROJECT_DIR) + 1) => $file->getContents();
        }
    }

    private function allowedWrites(): array
    {
        $lines = file(self::ALLOWLIST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertIsArray($lines, 'Liste illisible : ' . self::ALLOWLIST);
        $allowedWrites = [];
        foreach ($lines as $line) {
            static::assertSame(1, preg_match('/^(\S+) (\d+)$/', $line, $matches), 'Ligne mal formée dans ' . basename(self::ALLOWLIST) . ' : ' . $line);
            $allowedWrites[$matches[1]] = (int)$matches[2];
        }

        return $allowedWrites;
    }
}
