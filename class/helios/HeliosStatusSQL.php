<?php

namespace S2lowLegacy\Class\helios;

use Exception;
use S2low\Enum\HeliosStatus;
use S2lowLegacy\Lib\SQLQuery;

/**
 * @deprecated v4.3.12
 */
class HeliosStatusSQL
{
    public function __construct(private SQLQuery $sqlQuery)
    {
    }

    /**
     * @throws Exception
     */
    public function getAllStatus(): array
    {
        $sql = 'SELECT id, name FROM helios_status ORDER BY id';
        return $this->sqlQuery->query($sql);
    }



    public static function getStatusLibelle($status_id)
    {
        $status_libelle_list = [
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value => 'En attente de transmission au SAE',
            HeliosStatus::ERREUR_LORS_DE_L_ENVOI_SAE->value => "Erreur lors de l'envoi au SAE",
            HeliosStatus::ENVOYE_AU_SAE->value => 'Envoyé au SAE',
            HeliosStatus::ACCEPTE_PAR_SAE->value => 'Accepté par le SAE',
        ];

        return $status_libelle_list[$status_id] ?? $status_id;
    }
}
