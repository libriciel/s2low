<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class StorageObserverTest extends TestCase
{
    private const string FIXTURE = 'fixture.xml';
    private const int OLD_MODIFICATION_TIME = 1_600_000_000;

    private string $projectDir;
    private string $workspace;
    private string $sharedRoot;

    protected function setUp(): void
    {
        $base = sys_get_temp_dir() . '/storage-observer-test-' . bin2hex(random_bytes(4));
        $this->projectDir = "$base/projet";
        $this->workspace = "$base/espace";
        $this->sharedRoot = "$base/partage";
        (new Filesystem())->mkdir([$this->projectDir, "$this->workspace/existant", "$this->sharedRoot/autre"]);
        file_put_contents("$this->projectDir/" . self::FIXTURE, '<acquit/>');
        file_put_contents("$this->workspace/existant/residu.txt", 'résidu');
        touch("$this->workspace/existant/residu.txt", self::OLD_MODIFICATION_TIME);
        file_put_contents("$this->sharedRoot/autre/cache.txt", 'cache');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(dirname($this->projectDir));
    }

    public function testReportsNoChangeWhenThePageOnlyReads(): void
    {
        $observer = $this->observer();
        $observer->placeFiles(['{espace}/reponses/acquit.xml' => self::FIXTURE], $this->projectDir);

        static::assertSame(['(aucun changement)'], $observer->changes());
    }

    public function testReportsAFileRewrittenWithTheSameContent(): void
    {
        $observer = $this->observer();
        $observer->placeFiles([], $this->projectDir);

        file_put_contents("$this->workspace/existant/residu.txt", 'résidu');

        static::assertSame(
            ['écrit {espace}/existant/residu.txt 7 octets sha256 ' . hash('sha256', 'résidu')],
            $observer->changes()
        );
    }

    public function testReportsCreatedAndDeletedFiles(): void
    {
        $observer = $this->observer();
        $observer->placeFiles(['{partage}/depot/enveloppe.xml' => self::FIXTURE], $this->projectDir);

        unlink("$this->sharedRoot/depot/enveloppe.xml");
        mkdir("$this->workspace/nouveau");
        file_put_contents("$this->workspace/nouveau/sortie.xml", 'ok');

        static::assertSame(
            ['supprimé {partage}/depot/enveloppe.xml', 'écrit {espace}/nouveau/sortie.xml 2 octets sha256 ' . hash('sha256', 'ok')],
            $observer->changes()
        );
    }

    public function testIgnoresTheSharedRootOutsideTheDirectoriesOfPlacedFiles(): void
    {
        $observer = $this->observer();
        $observer->placeFiles(['{partage}/depot/enveloppe.xml' => self::FIXTURE], $this->projectDir);

        file_put_contents("$this->sharedRoot/autre/cache.txt", 'cache modifié');

        static::assertSame(['(aucun changement)'], $observer->changes());
    }

    public function testRestoresTheStorageAsItWasBeforeTheScenario(): void
    {
        $observer = $this->observer();
        $observer->placeFiles(['{espace}/reponses/acquit.xml' => self::FIXTURE], $this->projectDir);
        file_put_contents("$this->workspace/existant/residu.txt", 'écrasé');
        file_put_contents("$this->workspace/reponses/cree.txt", 'créé');

        $observer->restore();

        static::assertSame('résidu', file_get_contents("$this->workspace/existant/residu.txt"));
        static::assertSame(self::OLD_MODIFICATION_TIME, filemtime("$this->workspace/existant/residu.txt"));
        static::assertDirectoryDoesNotExist("$this->workspace/reponses");
    }

    private function observer(): StorageObserver
    {
        return new StorageObserver($this->workspace, ['espace' => $this->workspace, 'partage' => $this->sharedRoot]);
    }
}
