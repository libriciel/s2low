<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

final readonly class XdebugModes
{
    private const array MODES_RECORDING_RAW_HEADERS = ['coverage', 'develop'];
    private const string MODE_KEEPING_THE_VARIABLES_OF_RECENT_EXCEPTIONS = 'develop';

    /**
     * @param list<string> $activeModes
     */
    public function __construct(private array $activeModes)
    {
    }

    public static function ofThisProcess(): self
    {
        return new self(function_exists('xdebug_info') ? array_values(xdebug_info('mode')) : []);
    }

    // En CLI, headers_list() est toujours vide : seul Xdebug relève ce que header() envoie.
    public function recordsRawHeaders(): bool
    {
        return array_intersect(self::MODES_RECORDING_RAW_HEADERS, $this->activeModes) !== [];
    }

    // En mode develop, Xdebug garde les variables locales des fonctions traversées par les dernières exceptions levées :
    // un objet qui y vit n'est détruit que plusieurs exceptions plus tard, hors de la page qui l'a créé.
    public function delaysDestructionAfterAnException(): bool
    {
        return in_array(self::MODE_KEEPING_THE_VARIABLES_OF_RECENT_EXCEPTIONS, $this->activeModes, true);
    }
}
