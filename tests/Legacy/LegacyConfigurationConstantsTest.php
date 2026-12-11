<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class LegacyConfigurationConstantsTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../..';
    private const string ALLOWLIST = __DIR__ . '/allowlists/configuration-constants.txt';
    private const string DEFINITION = '/^\s*define\(\s*[\'"]([A-Z0-9_]+)[\'"]/m';
    private const array PHP_DEFINITION_FILES = ['config/config.php', 'config/config-static.php'];
    private const array DEFINITION_FILES = [...self::PHP_DEFINITION_FILES, 'docker/app/generate-config.sh'];
    private const array SCANNED_DIRECTORIES = [
        'bin', 'class', 'config', 'controller', 'cron', 'docker-resources', 'init', 'integration_tests', 'lib',
        'model', 'public', 'public.ssl', 'script', 'src', 'template', 'test', 'tests',
    ];
    private const array DYNAMIC_ACCESS_FUNCTIONS = ['defined', 'constant'];
    private const array TOKENS_PRECEDING_A_MEMBER_NAME = [
        T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_CONST, T_FUNCTION,
    ];

    public function testNoConfigurationConstantIsDefinedOutsideTheAllowlist(): void
    {
        $unexpectedConstants = array_diff($this->definedConstants(), $this->allowlistedConstants());

        static::assertSame(
            [],
            array_values($unexpectedConstants),
            'Ces constantes de configuration sont définies sans figurer dans ' . basename(self::ALLOWLIST)
            . ' : une nouvelle valeur de configuration est un paramètre injecté, et la liste ne peut que rétrécir.'
        );
    }

    public function testEveryAllowlistedConstantIsStillDefined(): void
    {
        $staleEntries = array_diff($this->allowlistedConstants(), $this->definedConstants());

        static::assertSame(
            [],
            array_values($staleEntries),
            'Ces constantes ne sont plus définies : les retirer de ' . basename(self::ALLOWLIST) . '.'
        );
    }

    public function testEveryDefinedConstantIsReadSomewhere(): void
    {
        $unreadConstants = array_diff($this->definedConstants(), $this->readConstants());

        static::assertSame(
            [],
            array_values($unreadConstants),
            'Ces constantes de configuration ne sont lues nulle part : supprimer leur définition.'
        );
    }

    private function definedConstants(): array
    {
        $constants = [];
        foreach (self::DEFINITION_FILES as $definitionFile) {
            $contents = file_get_contents(self::PROJECT_DIR . '/' . $definitionFile);
            static::assertIsString($contents, 'Fichier de définition illisible : ' . $definitionFile);
            preg_match_all(self::DEFINITION, $contents, $matches);
            $constants = [...$constants, ...$matches[1]];
        }
        $constants = array_values(array_unique($constants));
        sort($constants);

        return $constants;
    }

    private function allowlistedConstants(): array
    {
        $constants = file(self::ALLOWLIST, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        static::assertIsArray($constants, 'Liste illisible : ' . self::ALLOWLIST);

        return $constants;
    }

    private function readConstants(): array
    {
        $candidates = array_flip($this->definedConstants());
        $directories = array_map(
            static fn (string $directory): string => self::PROJECT_DIR . '/' . $directory,
            self::SCANNED_DIRECTORIES
        );
        $readConstants = [];
        foreach ((new Finder())->files()->in($directories)->name(['*.php', 'console']) as $file) {
            $path = substr($file->getPathname(), strlen(self::PROJECT_DIR) + 1);
            $isDefinitionFile = in_array($path, self::PHP_DEFINITION_FILES, true);
            $readConstants += $this->constantsReadIn($file->getContents(), $candidates, $isDefinitionFile);
        }

        return array_keys($readConstants);
    }

    private function constantsReadIn(string $code, array $candidates, bool $isDefinitionFile): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($code),
            static fn (\PhpToken $token): bool => ! $token->isIgnorable()
        ));
        $readConstants = [];
        foreach ($tokens as $index => $token) {
            if ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED])) {
                $name = ltrim($token->text, '\\');
                $isMemberName = $index > 0 && $tokens[$index - 1]->is(self::TOKENS_PRECEDING_A_MEMBER_NAME);
                if (isset($candidates[$name]) && ! $isMemberName) {
                    $readConstants[$name] = true;
                }
                continue;
            }
            if ($isDefinitionFile || ! $token->is(T_CONSTANT_ENCAPSED_STRING) || $index < 2) {
                continue;
            }
            $name = trim($token->text, '\'"');
            $isDynamicAccess = $tokens[$index - 1]->text === '('
                && in_array(strtolower($tokens[$index - 2]->text), self::DYNAMIC_ACCESS_FUNCTIONS, true);
            if (isset($candidates[$name]) && $isDynamicAccess) {
                $readConstants[$name] = true;
            }
        }

        return $readConstants;
    }
}
