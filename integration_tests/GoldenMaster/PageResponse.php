<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use Symfony\Component\HttpFoundation\Response;

// Ce que la page a renvoyé : la réponse de Symfony, ou, quand la page a appelé exit() dans un sous-processus, la sortie
// qu'elle avait produite (PHP envoie alors cette sortie avec ses propres en-têtes, sans réponse de Symfony).
final readonly class PageResponse
{
    private const string PHP_DEFAULT_CONTENT_TYPE = 'text/html; charset=UTF-8';

    /**
     * @param array<string, string> $headers
     */
    private function __construct(public int $statusCode, public array $headers, public string $content)
    {
    }

    /**
     * @param list<string> $significantHeaders
     */
    public static function fromSymfony(Response $response, array $significantHeaders): self
    {
        $headers = [];
        foreach ($significantHeaders as $name) {
            if ($response->headers->has($name)) {
                $headers[$name] = (string)$response->headers->get($name);
            }
        }

        return new self($response->getStatusCode(), $headers, (string)$response->getContent());
    }

    public static function afterExit(string $output): self
    {
        return new self(Response::HTTP_OK, ['Content-Type' => self::PHP_DEFAULT_CONTENT_TYPE], $output);
    }

    public function isRedirection(): bool
    {
        return $this->statusCode >= 300 && $this->statusCode < 400;
    }
}
