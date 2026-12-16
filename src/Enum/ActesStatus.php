<?php

declare(strict_types=1);

namespace S2low\Enum;

enum ActesStatus: int
{
    case ERREUR = -1;
    case ANNULE = 0;
    case POSTE = 1;
    case EN_ATTENTE_DE_TRANSMISSION = 2;
    case TRANSMIS = 3;
    case ACQUITTEMENT_RECU = 4;
    case VALIDE = 5;
    case REFUSE = 6;
    case DOCUMENT_RECU = 7;
    case ACQUITTEMENT_ENVOYE = 8;
    case DOCUMENT_ENVOYE = 9;
    case REFUS_D_ENVOI = 10;
    case ACQUITTEMENT_DE_DOCUMENT_RECU = 11;
    case ENVOYE_AU_SAE = 12;
    case ARCHIVE_PAR_LE_SAE = 13;
    case ERREUR_LORS_DE_L_ARCHIVAGE = 14;
    case RECU_PAR_LE_SAE = 15;
    case DETRUITE = 16;
    case EN_ATTENTE_D_ETRE_POSTEE = 17;
    case EN_ATTENTE_D_ETRE_SIGNEE = 18;
    case EN_ATTENTE_DE_TRANSMISSION_SAE = 19;
    case ERREUR_LORS_DE_L_ENVOI_SAE = 20;
    case DOCUMENT_RECU_SANS_AR = 21;
    case ERREUR_SAE_DOCUMENTS_INDISPONIBLES = 22;
}
