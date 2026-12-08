<?php

use PHPUnit\Framework\TestCase;
use S2lowLegacy\Class\TGZExtractor;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

class TGZExtractorTest extends TestCase
{
    private string $workDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workDir = sys_get_temp_dir() . '/tgz_extractor_' . bin2hex(random_bytes(6));
        mkdir($this->workDir . '/source', 0777, true);
        mkdir($this->workDir . '/extracted');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->workDir);
        parent::tearDown();
    }

    public function testMemberNameStartingWithDashIsExtractedAndNotReadAsTarOption(): void
    {
        $marker = $this->workDir . '/marker';
        $memberName = '--to-command=sh';
        $content = "%PDF-1.4\ntouch " . escapeshellarg($marker) . "\n";
        file_put_contents($this->workDir . '/source/' . $memberName, $content);
        $archivePath = $this->workDir . '/envelope.tar.gz';
        (new Process(['tar', 'czf', $archivePath, '-C', $this->workDir . '/source', '--', $memberName]))->mustRun();

        $tgzExtractor = new TGZExtractor($this->workDir . '/extracted');
        $tgzExtractor->extract($archivePath, $memberName);

        static::assertFileDoesNotExist($marker, 'The archive member name was read as a tar option');
        static::assertStringEqualsFile($this->workDir . '/extracted/' . $memberName, $content);
    }
}
