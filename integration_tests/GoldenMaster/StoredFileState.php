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

    public function fingerprint(): string
    {
        return BodyNormalizer::fingerprint($this->content);
    }

    public function writeTo(string $path): void
    {
        if (file_put_contents($path, $this->content) === false || !touch($path, $this->modifiedAt)) {
            throw new RuntimeException("Rétablissement de $path impossible");
        }
    }
}
