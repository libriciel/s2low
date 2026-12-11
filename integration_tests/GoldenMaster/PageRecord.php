<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

// Ce qu'une page a produit pour un scénario, mis en texte pour être comparé ligne à ligne à la référence.
final readonly class PageRecord
{
    private const string INDENTATION = '  ';

    /**
     * @param array<string, string> $headers
     * @param list<string> $session
     * @param array<string, list<string>> $tables
     * @param list<string> $interceptedErrors
     * @param list<string> $diagnostics
     * @param array<string, list<string>> $observations sections propres aux scénarios qui les déclarent (stockage…)
     */
    public function __construct(
        private int $statusCode,
        private array $headers,
        private array $session,
        private array $interceptedErrors,
        private array $diagnostics,
        private string $body,
        private array $tables,
        private array $observations = [],
    ) {
    }

    public function toText(): string
    {
        $sections = [
            "statut: $this->statusCode",
            $this->section('en-têtes', array_map(
                static fn(string $name, string $value): string => "$name: $value",
                array_keys($this->headers),
                $this->headers
            )),
            $this->section('session', $this->session),
            $this->section('exceptions interceptées', $this->interceptedErrors),
            $this->section('diagnostics PHP', $this->diagnostics),
            $this->section('corps', explode("\n", $this->body)),
        ];
        foreach ($this->observations as $title => $lines) {
            $sections[] = $this->section($title, $lines);
        }
        foreach ($this->tables as $table => $rows) {
            $sections[] = $this->section("table $table", $rows);
        }

        return implode("\n", $sections) . "\n";
    }

    /**
     * @param list<string> $lines
     */
    private function section(string $title, array $lines): string
    {
        if ($lines === []) {
            return "$title: (aucun)";
        }

        return "$title:\n" . implode("\n", array_map(
            static fn(string $line): string => rtrim(self::INDENTATION . str_replace("\n", "\n" . self::INDENTATION, $line)),
            $lines
        ));
    }
}
