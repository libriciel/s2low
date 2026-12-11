<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster\Doubles;

// Répond aux requêtes des CurlWrapper simulés avec les réponses du scénario, dans l'ordre de leur déclaration : la
// première réponse pas encore servie dont l'adresse correspond, sinon la dernière servie pour cette adresse.
final class SimulatedHttpServer
{
    /** @var array<int, true> */
    private array $served = [];

    /**
     * @param list<SimulatedHttpResponse> $responses
     */
    public function __construct(private readonly array $responses, private readonly ExternalCalls $calls)
    {
    }

    public function answer(string $request, string $url): ?SimulatedHttpResponse
    {
        $this->calls->add($request);
        $lastServed = null;
        foreach ($this->responses as $index => $response) {
            if (!$response->answers($url)) {
                continue;
            }
            if (!isset($this->served[$index])) {
                $this->served[$index] = true;

                return $response;
            }
            $lastServed = $response;
        }
        if ($lastServed === null) {
            $this->calls->add('  (aucune réponse simulée : la page voit une erreur de connexion)');
        }

        return $lastServed;
    }
}
