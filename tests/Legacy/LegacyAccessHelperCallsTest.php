<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class LegacyAccessHelperCallsTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string ALLOWLIST = __DIR__ . '/allowlists/access-helper-calls.txt';
    private const string VOTERS_DIRECTORY = 'src/Security/';
    private const array SCANNED_DIRECTORIES = [
        'bin', 'class', 'config', 'controller', 'cron', 'init', 'lib', 'model', 'public', 'public.ssl', 'script', 'src', 'template',
    ];
    private const array ACCESS_HELPERS = [
        'administers', 'administersHelios', 'archivistCanAccess', 'canAccess', 'canAccessHeliosOf', 'canAccessNG', 'canEdit',
        'canEditUser', 'canGrantModule', 'canView', 'canWrite', 'checkDroit', 'checkSuperAdmin', 'isAnyAdmin', 'isArchivist',
        'isArchivistFor', 'isAuthorityAdmin', 'isAuthorityAdminFor', 'isGroupAdmin', 'isGroupAdminOrSuper',
        'isGroupOrSuperAdmin', 'isInGroup', 'isInGroupHelios', 'isSuper', 'isSuperAdmin',
    ];
    private const array CALL_OPERATORS = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON];
    private const array IGNORED_TOKENS = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    public function testNoFileCallsAnAccessHelperBeyondTheAllowlist(): void
    {
        $allowedCalls = $this->allowedCalls();
        $unexpectedCalls = [];
        foreach ($this->accessHelperCalls() as $call => $count) {
            if ($count > ($allowedCalls[$call] ?? 0)) {
                $unexpectedCalls[] = $call . ' ' . $count;
            }
        }

        static::assertSame(
            [],
            $unexpectedCalls,
            'Ces appels d\'aides d\'accès historiques dépassent ' . basename(self::ALLOWLIST)
            . ' : une décision d\'accès passe par un Voter (isGranted), et la liste ne peut que rétrécir.'
        );
    }

    public function testEveryAllowlistedCallStillExists(): void
    {
        $actualCalls = $this->accessHelperCalls();
        $staleEntries = [];
        foreach ($this->allowedCalls() as $call => $count) {
            if (($actualCalls[$call] ?? 0) < $count) {
                $staleEntries[] = $call . ' ' . $count;
            }
        }

        static::assertSame(
            [],
            $staleEntries,
            'Ces entrées de ' . basename(self::ALLOWLIST) . ' comptent plus d\'appels qu\'il n\'en reste : les décompter ou les retirer.'
        );
    }

    private function accessHelperCalls(): array
    {
        $calls = [];
        foreach ($this->scannedFiles() as $path => $contents) {
            foreach ($this->calledAccessHelpers($contents) as $helper) {
                $call = $path . ' ' . $helper;
                $calls[$call] = ($calls[$call] ?? 0) + 1;
            }
        }
        ksort($calls);

        return $calls;
    }

    private function calledAccessHelpers(string $contents): array
    {
        $tokens = array_values(array_filter(
            token_get_all($contents),
            static fn (array|string $token): bool => ! is_array($token) || ! in_array($token[0], self::IGNORED_TOKENS, true)
        ));
        $helpers = [];
        for ($index = 0; $index < count($tokens) - 2; $index++) {
            [$operator, $name, $openingParenthesis] = [$tokens[$index], $tokens[$index + 1], $tokens[$index + 2]];
            if (
                is_array($operator) && in_array($operator[0], self::CALL_OPERATORS, true)
                && is_array($name) && $name[0] === T_STRING && in_array($name[1], self::ACCESS_HELPERS, true)
                && $openingParenthesis === '('
            ) {
                $helpers[] = $name[1];
            }
        }

        return $helpers;
    }

    private function scannedFiles(): iterable
    {
        $directories = array_map(
            static fn (string $directory): string => self::PROJECT_DIR . '/' . $directory,
            self::SCANNED_DIRECTORIES
        );
        foreach ((new Finder())->files()->in($directories)->name('*.php')->sortByName() as $file) {
            $path = substr($file->getPathname(), strlen(self::PROJECT_DIR) + 1);
            if (! str_starts_with($path, self::VOTERS_DIRECTORY)) {
                yield $path => $file->getContents();
            }
        }
    }

    private function allowedCalls(): array
    {
        $lines = file(self::ALLOWLIST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertIsArray($lines, 'Liste illisible : ' . self::ALLOWLIST);
        $allowedCalls = [];
        foreach ($lines as $line) {
            static::assertSame(1, preg_match('/^(\S+ \S+) (\d+)$/', $line, $matches), 'Ligne mal formée dans ' . basename(self::ALLOWLIST) . ' : ' . $line);
            $allowedCalls[$matches[1]] = (int)$matches[2];
        }

        return $allowedCalls;
    }
}
