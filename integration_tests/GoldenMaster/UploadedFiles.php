<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use RuntimeException;

// Fichiers qu'un scénario poste (clé « files »), rangés dans $_FILES comme PHP le fait pour une requête multipart. En
// test, move_uploaded_file_wrapper() renomme le fichier temporaire : chaque fichier posté est donc une copie, faite dans
// un dossier propre au harnais et retirée après le scénario, pour que la page ne déplace jamais la fixture du dépôt.
final class UploadedFiles
{
    private const string DIRECTORY = 'golden-master-televersement';

    private string $directory;
    private int $copiedFiles = 0;

    public function __construct(private readonly string $projectDir)
    {
        $this->directory = sys_get_temp_dir() . '/' . self::DIRECTORY;
    }

    // Un champ vaut une fixture (name="champ") ou une liste de fixtures (name="champ[]").
    /**
     * @param array<string, string|list<string>> $files
     * @return array<string, array<string, string|int|list<string|int>>>
     */
    public function post(array $files): array
    {
        $this->remove();
        if (!mkdir($this->directory, 0777, true)) {
            throw new RuntimeException("Création du dossier $this->directory impossible");
        }

        return array_map(
            fn(string|array $fixtures): array => is_string($fixtures) ? $this->uploaded($fixtures) : $this->uploadedList($fixtures),
            $files
        );
    }

    public function remove(): void
    {
        if (!is_dir($this->directory)) {
            return;
        }
        foreach (glob("$this->directory/*") ?: [] as $file) {
            if (!unlink($file)) {
                throw new RuntimeException("Suppression de $file impossible");
            }
        }
        if (!rmdir($this->directory)) {
            throw new RuntimeException("Suppression du dossier $this->directory impossible");
        }
    }

    /**
     * @param list<string> $fixtures
     * @return array<string, list<string|int>>
     */
    private function uploadedList(array $fixtures): array
    {
        $uploaded = array_map($this->uploaded(...), $fixtures);

        return array_combine(
            ['name', 'type', 'tmp_name', 'error', 'size'],
            array_map(static fn(string $key): array => array_column($uploaded, $key), ['name', 'type', 'tmp_name', 'error', 'size'])
        );
    }

    /**
     * @return array{name: string, type: string, tmp_name: string, error: int, size: int}
     */
    private function uploaded(string $fixture): array
    {
        $source = "$this->projectDir/$fixture";
        $copy = sprintf('%s/%d-%s', $this->directory, ++$this->copiedFiles, basename($source));
        if (!copy($source, $copy)) {
            throw new RuntimeException("Copie de $fixture pour le téléversement impossible");
        }
        $size = filesize($copy);
        if ($size === false) {
            throw new RuntimeException("Taille de $copy illisible");
        }

        return ['name' => basename($source), 'type' => 'application/octet-stream', 'tmp_name' => $copy, 'error' => UPLOAD_ERR_OK, 'size' => $size];
    }
}
