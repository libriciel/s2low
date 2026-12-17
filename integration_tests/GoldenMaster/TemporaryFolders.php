<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use S2lowLegacy\Class\TmpFolder;

// Une page qui ne supprime pas son dossier temporaire (TmpFolder::create(), « tedetis_tmp_folder_<mt_rand> ») le laisse dans
// le dossier temporaire du système. La graine de mt_rand étant fixée avant chaque scénario, le scénario suivant tire le même
// nom et TmpFolder::create() lève « le répertoire existe » : le résultat dépendrait de ce qui a tourné avant. Les dossiers
// apparus pendant le scénario sont retirés après lui.
final class TemporaryFolders
{
    private const string PATTERN = '/tedetis_tmp_folder_*';

    /** @param list<string> $existingBefore */
    private function __construct(private readonly array $existingBefore)
    {
    }

    public static function observe(): self
    {
        return new self(self::all());
    }

    public function removeCreatedSince(): void
    {
        $tmpFolder = new TmpFolder();
        foreach (array_diff(self::all(), $this->existingBefore) as $createdFolder) {
            $tmpFolder->delete($createdFolder);
        }
    }

    /** @return list<string> */
    private static function all(): array
    {
        return glob(sys_get_temp_dir() . self::PATTERN, GLOB_ONLYDIR) ?: [];
    }
}
