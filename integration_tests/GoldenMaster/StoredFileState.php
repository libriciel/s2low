<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use RuntimeException;

final readonly class StoredFileState
{
    private function __construct(private string $content, public int $modifiedAt)
    {
    }

    public static function of(string $path): self
    {
        $content = file_get_contents($path);
        $modifiedAt = filemtime($path);
        if ($content === false || $modifiedAt === false) {
            throw new RuntimeException("Lecture de $path impossible");
        }

        return new self($content, $modifiedAt);
    }

    public function modifiedAgain(int $modifiedAt): self
    {
        return new self($this->content, $modifiedAt);
    }

    public function isUnchangedIn(self $other): bool
    {
        return $this->content === $other->content && $this->modifiedAt === $other->modifiedAt;
    }

    // Une archive tar.gz date ses entrées et son en-tête gzip : ses octets, et parfois sa taille compressée, changent à
    // chaque exécution. Elle est décrite entrée par entrée.
    public function fingerprint(): string
    {
        $archive = $this->storedArchive();
        if ($archive !== null) {
            return "archive tar.gz datée, entrées :\n" . $archive;
        }

        return BodyNormalizer::fingerprint($this->content);
    }

    public function isDatedArchive(): bool
    {
        return $this->storedArchive() !== null;
    }

    public function sizeBytes(): int
    {
        return strlen($this->content);
    }

    private function storedArchive(): ?string
    {
        return (new BodyNormalizer())->storedArchive($this->content);
    }

    public function writeTo(string $path): void
    {
        if (file_put_contents($path, $this->content) === false || !touch($path, $this->modifiedAt)) {
            throw new RuntimeException("Rétablissement de $path impossible");
        }
    }
}
