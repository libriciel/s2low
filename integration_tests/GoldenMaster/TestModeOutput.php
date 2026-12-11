<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use RuntimeException;

// Sépare de la sortie brute d'une page ce que le mode test (TESTING_ENVIRONNEMENT) et l'affichage des erreurs y mêlent.
final readonly class TestModeOutput
{
    private const string EMITTED_HEADER = "/^header\('(.*)','1?','-?\d+'\) called\n/m";
    private const string XDEBUG_VAR_DUMP_LOCATION = '#/[\w./-]+\.php:\d+:\n(?=string\(\d+\) ")#';
    private const string DUMPED_STRING = '/string\((\d+)\) "/';
    private const string PHP_DIAGNOSTIC = '/\n(Deprecated|Notice|Warning|Fatal error|Recoverable fatal error): (.*) in (\S+) on line \d+\n'
        . '(?:\nCall Stack:\n(?:[ \t]+\d.*\n)*\n)?/';
    private const array EXIT_MESSAGES = ['exit() called', 'Exit !'];
    private const string HEADERS_ALREADY_SENT = '/\(output started at \S+\)/';

    /**
     * @param list<array{string, string}> $emittedHeaders
     * @param list<string> $interceptedErrors
     * @param list<string> $diagnostics
     */
    private function __construct(
        public array $emittedHeaders,
        public array $interceptedErrors,
        public array $diagnostics,
        public string $body,
    ) {
    }

    public static function parse(string $rawOutput): self
    {
        $emittedHeaders = [];
        $output = self::extract(self::EMITTED_HEADER, $rawOutput, static function (array $match) use (&$emittedHeaders): void {
            [$name, $value] = explode(':', $match[1], 2) + [1 => ''];
            $emittedHeaders[] = [$name, trim($value)];
        });

        $diagnostics = [];
        $output = self::extract(self::PHP_DIAGNOSTIC, $output, static function (array $match) use (&$diagnostics): void {
            $diagnostics[] = "$match[1]: $match[2] in $match[3]";
        });

        $output = self::replace(self::XDEBUG_VAR_DUMP_LOCATION, '', $output);
        [$interceptedErrors, $output] = self::extractDumpedStrings($output);

        return new self($emittedHeaders, $interceptedErrors, $diagnostics, $output);
    }

    private static function extract(string $pattern, string $subject, callable $collect): string
    {
        $result = preg_replace_callback($pattern, static function (array $match) use ($collect): string {
            $collect($match);

            return '';
        }, $subject);
        if ($result === null) {
            throw new RuntimeException("Échec de l'expression $pattern : " . preg_last_error_msg());
        }

        return $result;
    }

    private static function replace(string $pattern, string $replacement, string $subject): string
    {
        $result = preg_replace($pattern, $replacement, $subject);
        if ($result === null) {
            throw new RuntimeException("Échec de l'expression $pattern : " . preg_last_error_msg());
        }

        return $result;
    }

    /**
     * @return array{list<string>, string}
     */
    private static function extractDumpedStrings(string $output): array
    {
        $messages = [];
        $remainder = '';
        $offset = 0;
        while (preg_match(self::DUMPED_STRING, $output, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1];
            $length = (int)$match[1][0];
            $contentStart = $start + strlen($match[0][0]);
            if (substr($output, $contentStart + $length, 2) !== "\"\n") {
                $remainder .= substr($output, $offset, $contentStart - $offset);
                $offset = $contentStart;
                continue;
            }
            $remainder .= substr($output, $offset, $start - $offset);
            $message = substr($output, $contentStart, $length);
            if (!in_array($message, self::EXIT_MESSAGES, true)) {
                $messages[] = self::replace(self::HEADERS_ALREADY_SENT, '(output started at {SORTIE_PHPUNIT})', $message);
            }
            $offset = $contentStart + $length + 2;
        }

        return [$messages, $remainder . substr($output, $offset)];
    }
}
