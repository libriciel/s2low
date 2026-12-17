<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use PHPUnit\Framework\TestCase;

final class TemporaryFoldersTest extends TestCase
{
    private const string PREFIX = '/tedetis_tmp_folder_golden_master_test_';

    private string $folderBefore;
    private string $folderCreatedAfter;

    protected function setUp(): void
    {
        $this->folderBefore = sys_get_temp_dir() . self::PREFIX . 'avant';
        $this->folderCreatedAfter = sys_get_temp_dir() . self::PREFIX . 'apres';
        mkdir($this->folderBefore);
    }

    protected function tearDown(): void
    {
        foreach ([$this->folderBefore, $this->folderCreatedAfter] as $folder) {
            if (is_dir($folder)) {
                array_map(unlink(...), glob("$folder/*") ?: []);
                rmdir($folder);
            }
        }
    }

    public function testRemovesTheFoldersCreatedAfterTheObservationAndKeepsTheOthers(): void
    {
        $observed = TemporaryFolders::observe();
        mkdir($this->folderCreatedAfter);
        file_put_contents("$this->folderCreatedAfter/archive.pdf", 'contenu');

        $observed->removeCreatedSince();

        static::assertDirectoryDoesNotExist($this->folderCreatedAfter);
        static::assertDirectoryExists($this->folderBefore);
    }

    public function testIgnoresTheFoldersWhoseNameDoesNotComeFromTmpFolder(): void
    {
        $observed = TemporaryFolders::observe();
        $otherFolder = sys_get_temp_dir() . '/golden_master_autre_dossier';
        mkdir($otherFolder);

        $observed->removeCreatedSince();

        static::assertDirectoryExists($otherFolder);
        rmdir($otherFolder);
    }
}
