<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster\Doubles;

use S2lowLegacy\Class\CurlWrapper;

// Remplace la requête cURL par une réponse simulée et relève la requête : verbe, adresse, champs, fichiers (nom et
// empreinte). Les identifiants de connexion (CURLOPT_USERPWD) ne sont pas relevés.
final class SimulatedCurlWrapper extends CurlWrapper
{
    private const array SUCCESS_CODES = [200, 201];

    private string $verb = '';
    private string $rawBody = '';
    /** @var array<string, mixed> */
    private array $fields = [];
    /** @var array<string, string> */
    private array $files = [];
    private string $lastError = '';
    private string|false $lastOutput = false;
    private int $lastHttpCode = 0;

    public function __construct(private readonly SimulatedHttpServer $server)
    {
        parent::__construct();
    }

    public function setProperties($properties, $values)
    {
        if ($properties === CURLOPT_CUSTOMREQUEST) {
            $this->verb = (string)$values;
        }
        if ($properties === CURLOPT_POSTFIELDS) {
            $this->rawBody = is_array($values) ? ExternalCalls::json($values) : (string)$values;
        }
        parent::setProperties($properties, $values);
    }

    public function addPostData($name, $value)
    {
        $this->fields[$name][] = $value;
    }

    public function addPostFile($field, $filePath, $fileName = false, $contentType = 'application/octet-stream', $contentTransferEncoding = false)
    {
        $content = is_file($filePath) ? (string)file_get_contents($filePath) : '';
        $this->files[$field] = ($fileName ?: basename($filePath)) . ' ' . strlen($content) . ' octets sha256 ' . hash('sha256', $content);
    }

    public function get($url)
    {
        $response = $this->server->answer($this->request($url), $url);
        if ($response === null) {
            $this->lastError = 'Erreur de connexion au serveur : (simulée) aucune réponse';

            return false;
        }
        $this->lastHttpCode = $response->statusCode;
        $this->lastOutput = $response->body;
        if (!in_array($response->statusCode, self::SUCCESS_CODES, true)) {
            $this->lastError = "Erreur HTTP : Code $response->statusCode";

            return false;
        }
        $this->lastError = '';

        return $response->body;
    }

    public function getLastError()
    {
        return $this->lastError;
    }

    public function getLastOutput()
    {
        return $this->lastOutput;
    }

    public function getLastHttpCode()
    {
        return $this->lastHttpCode;
    }

    public function getHTTPCode()
    {
        return $this->lastHttpCode;
    }

    private function request(string $url): string
    {
        $hasBody = $this->fields !== [] || $this->files !== [] || $this->rawBody !== '';
        $verb = $this->verb !== '' ? $this->verb : ($hasBody ? 'POST' : 'GET');
        $request = "HTTP $verb $url";
        if ($this->fields !== []) {
            $request .= ' champs ' . ExternalCalls::json(array_map(
                static fn(array $values): mixed => count($values) === 1 ? $values[0] : $values,
                $this->fields
            ));
        }
        if ($this->rawBody !== '') {
            $request .= " corps $this->rawBody";
        }
        if ($this->files !== []) {
            $request .= ' fichiers ' . ExternalCalls::json($this->files);
        }

        return $request;
    }
}
