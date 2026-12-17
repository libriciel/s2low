<?php

declare(strict_types=1);

namespace S2low\Enum;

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

    public static function valuesArchivableBySaeWorker(): array
    {
        return [
            self::INFORMATION_DISPONIBLE->value,
            self::ACQUITTE->value,
            self::REFUSE->value,
            self::REFUSE_PAR_SAE->value,
            self::ERREUR_LORS_DE_L_ENVOI_SAE->value,
        ];
    }

    public function isArchivableBySaeWorker(): bool
    {
        return in_array($this->value, self::valuesArchivableBySaeWorker(), true);
    }

    public static function valuesOfferingManualSaeArchiving(): array
    {
        return [
            self::INFORMATION_DISPONIBLE->value,
            self::ACQUITTE->value,
            self::REFUSE_PAR_SAE->value,
            self::ERREUR_LORS_DE_L_ENVOI_SAE->value,
        ];
    }

    public static function valuesSelectableForSaeArchiving(): array
    {
        return [
            self::ACQUITTE->value,
            self::INFORMATION_DISPONIBLE->value,
            self::REFUSE_PAR_SAE->value,
            self::ERREUR_LORS_DE_L_ENVOI_SAE->value,
        ];
    }

    public static function valuesOfferingRollbackToPosted(): array
    {
        return [self::EN_ATTENTE->value, self::TRANSMIS->value, self::ERREUR->value, self::EN_TRAITEMENT->value];
    }

    public static function valuesInProgress(): array
    {
        return [self::POSTE->value, self::EN_ATTENTE->value, self::TRANSMIS->value, self::ATTENTE_SIGNEE->value, self::ATTENTE_POSTEE->value];
    }
}
