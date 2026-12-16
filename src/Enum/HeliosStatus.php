<?php

declare(strict_types=1);

namespace S2low\Enum;

use ValueError;

enum HeliosStatus: int
{
    case ERREUR = -1;
    case ANNULE = 0;
    case POSTE = 1;
    case EN_ATTENTE = 2;
    case TRANSMIS = 3;
    case ACQUITTE = 4;
    case VALIDE = 5;
    case REFUSE = 6;
    case EN_TRAITEMENT = 7;
    case INFORMATION_DISPONIBLE = 8;
    case ENVOYE_AU_SAE = 9;
    case ACCEPTE_PAR_SAE = 10;
    case REFUSE_PAR_SAE = 11;
    case ATTENTE_SIGNEE = 13;
    case ATTENTE_POSTEE = 14;
    case EN_ATTENTE_TRANSMISSION_SAE = 19;
    case ERREUR_LORS_DE_L_ENVOI_SAE = 20;
    case A_DETRUIRE = 21;
    case DETRUITE = 22;
    case ERREUR_SAE_DOCUMENTS_INDISPONIBLES = 23;
    case TRANSMIS_SANS_ACK = 24;

    private const array STATUSES_UNKNOWN_TO_THE_STATUS_API = [self::A_DETRUIRE, self::ERREUR_SAE_DOCUMENTS_INDISPONIBLES];

    public static function fromStatusApi(int $value): self
    {
        $status = self::from($value);
        if (in_array($status, self::STATUSES_UNKNOWN_TO_THE_STATUS_API, true)) {
            throw new ValueError(sprintf('%d is not a valid backing value for enum %s', $value, self::class));
        }

        return $status;
    }
}
