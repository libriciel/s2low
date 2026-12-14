<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

// Dépose les fichiers qu'un scénario déclare dans le stockage des pages, relève ce que la page y écrit ou supprime,
// puis remet le stockage dans l'état où il l'a trouvé. Le stockage d'une page legacy est le disque : en test, le
// stockage objet (S3, Swift) est désactivé et les pages lisent et écrivent sous ces racines.
final class StorageObserver
{
    private const string ROOT_PATTERN = '/^\{([A-Za-z_.]+)\}\/(.+)$/';
    // filemtime() compte en secondes : un fichier modifié dans la seconde qui précède la requête est vieilli d'autant,
    // pour qu'une réécriture à l'identique par la page change sa date.
    private const int AGE_BEFORE_REQUEST_SECONDS = 2;

    /** @var list<string> */
    private array $observedDirectories;
    /** @var array<string, StoredFileState> */
    private array $filesBefore = [];
    /** @var array<string, StoredFileState> */
    private array $originalFiles = [];
    /** @var list<string> */
    private array $originalDirectories = [];

    /**
     * @param string $workspaceRoot observée en entier
     * @param array<string, string> $roots chemin absolu de chaque racine où un scénario peut déposer, par nom
     */
    public function __construct(private readonly string $workspaceRoot, private readonly array $roots)
    {
        $this->observedDirectories = [$workspaceRoot];
    }

    /**
     * @param array<string, string> $storedFiles fichier d'origine (chemin depuis la racine du projet) par destination
     */
    public function placeFiles(array $storedFiles, string $projectDir): void
    {
        $destinations = array_map($this->absolutePath(...), array_keys($storedFiles));
        foreach ($destinations as $destination) {
            if (!str_starts_with($destination, $this->workspaceRoot)) {
                $this->observedDirectories[] = $this->topLevelDirectoryOf($destination);
            }
        }
        $this->observedDirectories = array_values(array_unique($this->observedDirectories));
        [$this->originalFiles, $this->originalDirectories] = $this->inventory();

        foreach (array_combine($destinations, $storedFiles) as $destination => $fixture) {
            $this->createDirectoryOf($destination);
            if (!copy("$projectDir/$fixture", $destination)) {
                throw new RuntimeException("Dépôt de $fixture en $destination impossible");
            }
        }
        [$this->filesBefore] = $this->inventory();
        $this->ageRecentFiles();
    }

    /**
     * @return list<string>
     */
    public function changes(): array
    {
        [$filesAfter] = $this->inventory();
        $changes = [];
        foreach ($filesAfter as $path => $state) {
            $before = $this->filesBefore[$path] ?? null;
            if ($before === null || !$before->isUnchangedIn($state)) {
                $changes[] = 'écrit ' . $this->displayedPath($path) . ' ' . $state->fingerprint();
            }
        }
        foreach (array_keys(array_diff_key($this->filesBefore, $filesAfter)) as $path) {
            $changes[] = 'supprimé ' . $this->displayedPath($path);
        }
        sort($changes);

        return $changes === [] ? ['(aucun changement)'] : $changes;
    }

    /**
     * @return list<int>
     */
    public function sizesOfWrittenDatedArchives(): array
    {
        [$filesAfter] = $this->inventory();
        $sizes = [];
        foreach ($filesAfter as $path => $state) {
            $before = $this->filesBefore[$path] ?? null;
            if ($state->isDatedArchive() && ($before === null || !$before->isUnchangedIn($state))) {
                $sizes[] = $state->sizeBytes();
            }
        }

        return $sizes;
    }

    public function restore(): void
    {
        [$filesAfter, $directoriesAfter] = $this->inventory();
        foreach (array_keys(array_diff_key($filesAfter, $this->originalFiles)) as $createdFile) {
            if (!unlink($createdFile)) {
                throw new RuntimeException("Suppression de $createdFile impossible");
            }
        }
        foreach ($this->originalFiles as $path => $original) {
            $current = $filesAfter[$path] ?? null;
            if ($current === null || !$original->isUnchangedIn($current)) {
                $this->createDirectoryOf($path);
                $original->writeTo($path);
            }
        }
        $createdDirectories = array_diff($directoriesAfter, $this->originalDirectories);
        rsort($createdDirectories);
        foreach ($createdDirectories as $directory) {
            if (!rmdir($directory)) {
                throw new RuntimeException("Suppression du dossier $directory impossible");
            }
        }
    }

    private function ageRecentFiles(): void
    {
        $limit = time() - self::AGE_BEFORE_REQUEST_SECONDS;
        foreach ($this->filesBefore as $path => $state) {
            if ($state->modifiedAt > $limit) {
                if (!touch($path, $limit)) {
                    throw new RuntimeException("Changement de la date de $path impossible");
                }
                $this->filesBefore[$path] = $state->modifiedAgain($limit);
            }
        }
    }

    private function absolutePath(string $destination): string
    {
        if (preg_match(self::ROOT_PATTERN, $destination, $match) !== 1 || !isset($this->roots[$match[1]])) {
            throw new InvalidArgumentException(
                "Destination « $destination » : la commencer par une racine de stockage, parmi {" . implode('}, {', array_keys($this->roots)) . '}'
            );
        }
        if (in_array('..', explode('/', $match[2]), true)) {
            throw new InvalidArgumentException("Destination « $destination » : « .. » interdit");
        }

        return rtrim($this->roots[$match[1]], '/') . '/' . $match[2];
    }

    private function topLevelDirectoryOf(string $path): string
    {
        foreach ($this->roots as $root) {
            $root = rtrim($root, '/') . '/';
            if (str_starts_with($path, $root)) {
                $relativePath = substr($path, strlen($root));
                if (!str_contains($relativePath, '/')) {
                    throw new InvalidArgumentException("Destination $path : la placer dans un sous-dossier de sa racine, seul observé");
                }

                return $root . explode('/', $relativePath)[0];
            }
        }
        throw new InvalidArgumentException("Destination $path hors des racines de stockage");
    }

    private function displayedPath(string $path): string
    {
        $roots = $this->roots;
        uasort($roots, static fn(string $left, string $right): int => strlen($right) <=> strlen($left));
        foreach ($roots as $name => $root) {
            $root = rtrim($root, '/') . '/';
            if (str_starts_with($path, $root)) {
                return '{' . $name . '}/' . substr($path, strlen($root));
            }
        }

        return $path;
    }

    /**
     * @return array{array<string, StoredFileState>, list<string>}
     */
    private function inventory(): array
    {
        clearstatcache();
        $files = [];
        $directories = [];
        foreach ($this->observedDirectories as $observedDirectory) {
            if (!is_dir($observedDirectory)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($observedDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            /** @var SplFileInfo $entry */
            foreach ($iterator as $entry) {
                if ($entry->isDir()) {
                    $directories[] = $entry->getPathname();
                    continue;
                }
                $files[$entry->getPathname()] = StoredFileState::of($entry->getPathname());
            }
        }

        return [$files, $directories];
    }

    private function createDirectoryOf(string $path): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException("Création du dossier $directory impossible");
        }
    }
}
