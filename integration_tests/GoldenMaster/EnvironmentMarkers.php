<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use RuntimeException;

// Remplace par des marqueurs nommés les valeurs qui dépendent de l'installation qui joue le test.
final class EnvironmentMarkers
{
    private const array CONSTANTS = ['WEBSITE_SSL', 'WEBSITE_MAIL', 'WEBSITE', 'EMAIL_ADMIN_TECHNIQUE', 'WEBMASTER', 'ACTES_TDT_MAIL_ADDRESS'];
    private const string TIMESTAMP = '/\b%s \d{2}:\d{2}:\d{2}(\.\d+)?([+-]\d{2}(:?\d{2})?)?/';
    private const string TIMESTAMP_MARKER = '{HORODATAGE_DU_JOUR}';
    private const string ACTES_INDEX_SUBMISSION_DATE = '/\b\d{4}-\d{2}-\d{2}[A-Z]{3,5}\d{2}:\d{2}:\d{2}\b/';
    private const string ACTES_INDEX_SUBMISSION_DATE_MARKER = '{IL_Y_A_4_HEURES}';
    private const string DATE = '/\b%s\b/';
    private const string DATE_MARKER = '{DATE_DU_JOUR}';
    private const string COMPACT_DATE_MARKER = '{DATE_DU_JOUR_AAAAMMJJ}';

    public static function apply(string $record): string
    {
        $markers = [];
        foreach (self::CONSTANTS as $constant) {
            $markers[rtrim((string)constant($constant), '/')] = '{' . $constant . '}';
        }
        uksort($markers, static fn(string $left, string $right): int => strlen($right) <=> strlen($left));

        $today = date('Y-m-d');
        $record = strtr($record, $markers);
        // Horodatage de l'exécution écrit par la base ou par date() (colonne logs.date).
        $record = self::replace(sprintf(self::TIMESTAMP, $today), self::TIMESTAMP_MARKER, $record);
        // Lien de admin/index.php calculé à « maintenant - 4 heures » au format Y-m-dTh:m:s.
        $record = self::replace(self::ACTES_INDEX_SUBMISSION_DATE, self::ACTES_INDEX_SUBMISSION_DATE_MARKER, $record);

        $record = self::replace(sprintf(self::DATE, $today), self::DATE_MARKER, $record);

        // Date du jour dans les noms de fichiers d'une enveloppe Actes (abc-TACT--123456789--20261214-1.tar.gz).
        return self::replace(sprintf(self::DATE, date('Ymd')), self::COMPACT_DATE_MARKER, $record);
    }

    private static function replace(string $pattern, string $marker, string $record): string
    {
        $result = preg_replace($pattern, $marker, $record);
        if ($result === null) {
            throw new RuntimeException("Échec de l'expression $pattern : " . preg_last_error_msg());
        }

        return $result;
    }
}
