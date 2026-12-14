<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster\Doubles;

use InvalidArgumentException;

// Réponse qu'un scénario prête au service HTTP appelé par la page, pour toute adresse qui contient « url ».
final readonly class SimulatedHttpResponse
{
    private const array KNOWN_KEYS = ['url', 'réponse', 'code'];
    private const int OK = 200;

    public function __construct(public string $urlPart, public string $body, public int $statusCode)
    {
    }

    public static function fromDeclaration(string $scenario, mixed $declaration): self
    {
        $isValid = is_array($declaration) && array_diff(array_keys($declaration), self::KNOWN_KEYS) === []
            && is_string($declaration['url'] ?? null) && is_string($declaration['réponse'] ?? null);
        if (!$isValid) {
            throw new InvalidArgumentException("$scenario : chaque réponse HTTP simulée déclare « url » et « réponse » (chaînes), et « code » au besoin");
        }

        return new self($declaration['url'], $declaration['réponse'], (int)($declaration['code'] ?? self::OK));
    }

    public function answers(string $url): bool
    {
        return str_contains($url, $this->urlPart);
    }
}
