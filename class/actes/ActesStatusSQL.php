<?php

namespace S2lowLegacy\Class\actes;

use S2lowLegacy\Lib\SQLQuery;

class ActesStatusSQL
{
    public function __construct(private readonly SQLQuery $sqlQuery)
    {
    }

    public function getAllStatus()
    {
        $sql = "SELECT id, name FROM actes_status ORDER BY id";
        $result = $this->sqlQuery->getConnection()->fetchAllKeyValue($sql);

        return $result;
    }

    public static function getStatusLibelle($status_id)
    {
        $status_libelle_list = [
            19 => "En attente de transmission au SAE",
            20 => "Erreur lors de l'envoi au SAE",
            12 => "Envoyé au SAE",
            13 => "Archivé par le SAE",
            14 => "Erreur lors de l'archivage",
        ];

        return $status_libelle_list[$status_id] ?? $status_id;
    }
}
