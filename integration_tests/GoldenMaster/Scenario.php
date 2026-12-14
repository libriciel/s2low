<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use IntegrationTests\GoldenMaster\Doubles\ExternalServices;
use InvalidArgumentException;
use S2low\Enum\UserRole;

final readonly class Scenario
{
    public const string ANONYMOUS = 'anonyme';

    private const array KNOWN_KEYS = ['id', 'type', 'role', 'method', 'query', 'form', 'files', 'given', 'tables', 'stockage', 'processus', 'externes', 'certificat', 'note'];
    private const string SEPARATE_PROCESS = 'séparé';
    private const array METHODS = ['GET', 'POST'];
    private const string ID_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';
    private const string TABLE_PATTERN = '/^[a-z_][a-z0-9_]*$/';

    public function __construct(
        public string $page,
        public string $id,
        public ScenarioKind $kind,
        public ?UserRole $role,
        public string $method,
        public array $query,
        public array $form,
        public array $files,
        public array $given,
        public array $tables,
        public ?array $storedFiles,
        public bool $runsInSeparateProcess,
        public ?ExternalServices $externalServices,
        public ?ClientCertificate $clientCertificate,
    ) {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new InvalidArgumentException("$page : identifiant de scénario « $id » invalide (minuscules, chiffres et tirets)");
        }
        if (!in_array($method, self::METHODS, true)) {
            throw new InvalidArgumentException("$page#$id : méthode « $method » non prise en charge");
        }
        foreach ($tables as $table) {
            if (!is_string($table) || preg_match(self::TABLE_PATTERN, $table) !== 1) {
                throw new InvalidArgumentException("$page#$id : nom de table invalide " . var_export($table, true));
            }
        }
        foreach ($given as $statement) {
            if (!is_string($statement)) {
                throw new InvalidArgumentException("$page#$id : « given » est une liste de requêtes SQL");
            }
        }
        foreach ($storedFiles ?? [] as $destination => $fixture) {
            if (!is_string($destination) || !is_string($fixture)) {
                throw new InvalidArgumentException("$page#$id : « stockage » associe chaque destination au fichier d'origine");
            }
        }
        foreach ($files as $fixtures) {
            if (!is_string($fixtures) && !(is_array($fixtures) && array_is_list($fixtures) && array_filter($fixtures, is_string(...)) === $fixtures)) {
                throw new InvalidArgumentException("$page#$id : « files » associe à chaque champ une fixture ou une liste de fixtures");
            }
        }
        foreach ([...$query, ...$form, ...$files] as $value) {
            if (!is_string($value) && !is_array($value)) {
                throw new InvalidArgumentException("$page#$id : les paramètres sont des chaînes, reçu " . var_export($value, true));
            }
        }
    }

    public static function fromDeclaration(string $page, array $declaration): self
    {
        $unknownKeys = array_diff(array_keys($declaration), self::KNOWN_KEYS);
        if ($unknownKeys !== []) {
            throw new InvalidArgumentException("$page : clé(s) inconnue(s) " . implode(', ', $unknownKeys));
        }
        foreach (['id', 'type', 'role'] as $requiredKey) {
            if (!isset($declaration[$requiredKey]) || !is_string($declaration[$requiredKey])) {
                throw new InvalidArgumentException("$page : clé « $requiredKey » obligatoire");
            }
        }

        return new self(
            $page,
            $declaration['id'],
            ScenarioKind::tryFrom($declaration['type'])
                ?? throw new InvalidArgumentException("$page#{$declaration['id']} : type « {$declaration['type']} » inconnu (nominal ou refus)"),
            self::roleFrom($page, $declaration['role']),
            $declaration['method'] ?? 'GET',
            $declaration['query'] ?? [],
            $declaration['form'] ?? [],
            $declaration['files'] ?? [],
            $declaration['given'] ?? [],
            $declaration['tables'] ?? [],
            array_key_exists('stockage', $declaration) ? ($declaration['stockage'] ?? []) : null,
            self::runsInSeparateProcess($page, $declaration),
            array_key_exists('externes', $declaration)
                ? ExternalServices::fromDeclaration("$page#{$declaration['id']}", $declaration['externes'] ?? [])
                : null,
            self::clientCertificateFrom($page, $declaration),
        );
    }

    public function name(): string
    {
        return "$this->page#$this->id";
    }

    public function referencePath(): string
    {
        return substr($this->page, 0, -strlen('.php')) . "/$this->id.txt";
    }

    public function requestUri(): string
    {
        $uri = "/$this->page";
        if ($this->query !== []) {
            $uri .= '?' . http_build_query($this->query);
        }

        return $uri;
    }

    private static function runsInSeparateProcess(string $page, array $declaration): bool
    {
        $process = $declaration['processus'] ?? null;
        if ($process !== null && $process !== self::SEPARATE_PROCESS) {
            throw new InvalidArgumentException("$page#{$declaration['id']} : « processus » ne prend que la valeur « " . self::SEPARATE_PROCESS . ' »');
        }

        return $process === self::SEPARATE_PROCESS;
    }

    private static function clientCertificateFrom(string $page, array $declaration): ?ClientCertificate
    {
        if (!array_key_exists('certificat', $declaration)) {
            return null;
        }

        return ClientCertificate::tryFrom((string)$declaration['certificat'])
            ?? throw new InvalidArgumentException("$page#{$declaration['id']} : « certificat » vaut « rgs » ou « non-rgs »");
    }

    private static function roleFrom(string $page, string $role): ?UserRole
    {
        if ($role === self::ANONYMOUS) {
            return null;
        }

        return UserRole::tryFrom($role)
            ?? throw new InvalidArgumentException("$page : rôle « $role » inconnu (SADM, GADM, ADM, USER, ARCH ou " . self::ANONYMOUS . ')');
    }
}
