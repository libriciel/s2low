<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster\Doubles;

// Appels que la page a émis vers les services externes remplacés, dans l'ordre.
final class ExternalCalls
{
    /** @var list<string> */
    private array $calls = [];

    public function add(string $call): void
    {
        $this->calls[] = $call;
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return $this->calls === [] ? ['(aucun appel)'] : $this->calls;
    }

    public static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
