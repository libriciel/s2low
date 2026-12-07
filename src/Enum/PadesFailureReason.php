<?php

declare(strict_types=1);

namespace S2low\Enum;

enum PadesFailureReason
{
    case DocumentModified;
    case DamagedSignature;
    case RewrittenAfterSigning;
    case UnreadableSignature;
    case UnverifiableSignature;
    case InvalidSignature;
    case MissingCertificate;
    case MissingSignatureDate;
    case UnreadableCertificate;
    case CertificateOutsideValidityPeriod;
    case CertificateRevoked;
    case UnreadablePdf;
    case Unknown;

    public static function fromPadesValidSignature(object $signature): self
    {
        $invalidityReason = $signature->invalidityReason ?? '';
        return match ($invalidityReason) {
            'Signed content does not match signature' => empty($signature->signingCert)
                ? self::UnverifiableSignature
                : self::DocumentModified,
            'Signature data has been tampered with' => self::DamagedSignature,
            'Invalid signature data structure' => self::UnreadableSignature,
            '' => self::InvalidSignature,
            default => self::Unknown,
        };
    }

    public static function fromCertificateError(string $error): self
    {
        return match (mb_strtolower(trim($error))) {
            'certificate has expired', 'certificate is not yet valid' => self::CertificateOutsideValidityPeriod,
            'certificate revoked', 'certificat révoqué' => self::CertificateRevoked,
            default => self::Unknown,
        };
    }

    public function explanation(string $technicalReason): string
    {
        return match ($this) {
            self::DocumentModified => 'document modifié après sa signature',
            self::DamagedSignature => 'signature endommagée ou mal enregistrée dans le PDF',
            self::RewrittenAfterSigning => 'PDF réenregistré après sa signature (fusion, compression ou conversion), '
                . 'ses signatures ne sont plus valables : déposez le fichier tel qu\'il est sorti de l\'outil de signature',
            self::UnreadableSignature
                => 'format de signature non reconnu (algorithme non supporté ou structure invalide)',
            self::UnverifiableSignature => 'signature impossible à vérifier (algorithme non supporté)',
            self::InvalidSignature => 'signature non valide',
            self::MissingCertificate => 'certificat du signataire absent de la signature',
            self::MissingSignatureDate => 'date de signature absente',
            self::UnreadableCertificate => 'certificat du signataire illisible',
            self::CertificateOutsideValidityPeriod => 'certificat expiré ou pas encore valide à la date de signature',
            self::CertificateRevoked => 'certificat révoqué à la date de signature',
            self::UnreadablePdf => 'PDF illisible ou corrompu',
            self::Unknown => $technicalReason !== '' ? $technicalReason : 'erreur non précisée',
        };
    }
}
