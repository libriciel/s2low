<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use RuntimeException;

// Remplace par des marqueurs nommés les valeurs qui dépendent de l'installation qui joue le test.
final class EnvironmentMarkers
{
    private const array CONSTANTS = ['WEBSITE_SSL', 'WEBSITE_MAIL', 'WEBSITE', 'EMAIL_ADMIN_TECHNIQUE'];
    private const string TIMESTAMP = '/\b%s \d{2}:\d{2}:\d{2}(\.\d+)?([+-]\d{2}(:?\d{2})?)?/';
    private const string TIMESTAMP_MARKER = '{HORODATAGE_DU_JOUR}';

    public static function apply(string $record): string
    {
        $markers = [];
        foreach (self::CONSTANTS as $constant) {
            $markers[rtrim((string)constant($constant), '/')] = '{' . $constant . '}';
        }
        uksort($markers, static fn(string $left, string $right): int => strlen($right) <=> strlen($left));

        return self::markTodaysTimestamps(strtr($record, $markers));
    }

    // Une écriture horodatée par la base ou par date() prend l'heure de l'exécution (colonne logs.date).
    private static function markTodaysTimestamps(string $record): string
    {
        $pattern = sprintf(self::TIMESTAMP, date('Y-m-d'));
        $result = preg_replace($pattern, self::TIMESTAMP_MARKER, $record);
        if ($result === null) {
            throw new RuntimeException("Échec de l'expression $pattern : " . preg_last_error_msg());
        }

        return $result;
    }
}
