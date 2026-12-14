<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class UploadedFilesTest extends TestCase
{
    private const string ACTE = 'acte.pdf';
    private const string ANNEXE = 'annexe.pdf';

    private string $projectDir;
    private UploadedFiles $uploadedFiles;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/uploaded-files-test-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->projectDir);
        file_put_contents("$this->projectDir/" . self::ACTE, 'acte');
        file_put_contents("$this->projectDir/" . self::ANNEXE, 'annexe jointe');
        $this->uploadedFiles = new UploadedFiles($this->projectDir);
    }

    protected function tearDown(): void
    {
        $this->uploadedFiles->remove();
        (new Filesystem())->remove($this->projectDir);
    }

    public function testPostsASingleFileUnderTheNameOfItsFixture(): void
    {
        $files = $this->uploadedFiles->post(['acte_pdf_file' => self::ACTE]);

        static::assertSame(self::ACTE, $files['acte_pdf_file']['name']);
        static::assertSame(4, $files['acte_pdf_file']['size']);
        static::assertSame(UPLOAD_ERR_OK, $files['acte_pdf_file']['error']);
        static::assertSame('acte', file_get_contents($files['acte_pdf_file']['tmp_name']));
    }

    public function testPostsAListOfFilesAsPhpDoesForAMultipleField(): void
    {
        $files = $this->uploadedFiles->post(['acte_attachments' => [self::ANNEXE, self::ACTE]]);

        static::assertSame([self::ANNEXE, self::ACTE], $files['acte_attachments']['name']);
        static::assertSame([13, 4], $files['acte_attachments']['size']);
        static::assertSame([UPLOAD_ERR_OK, UPLOAD_ERR_OK], $files['acte_attachments']['error']);
        static::assertCount(2, array_unique($files['acte_attachments']['tmp_name']));
    }

    public function testThePageMovingTheUploadedFileLeavesTheFixtureInPlace(): void
    {
        $files = $this->uploadedFiles->post(['enveloppe' => self::ACTE]);

        rename($files['enveloppe']['tmp_name'], "$this->projectDir/deplace.pdf");

        static::assertSame('acte', file_get_contents("$this->projectDir/" . self::ACTE));
    }

    public function testRemovesTheCopiesAfterTheScenario(): void
    {
        $files = $this->uploadedFiles->post(['acte_pdf_file' => self::ACTE]);

        $this->uploadedFiles->remove();

        static::assertFileDoesNotExist($files['acte_pdf_file']['tmp_name']);
    }
}
