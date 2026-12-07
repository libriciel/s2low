<?php

declare(strict_types=1);

namespace S2low\Services\Actes\Pades;

use DateTimeImmutable;

final class SignatureIdentity
{
    public readonly ?string $signer;

    public function __construct(?string $signer = null, public readonly ?DateTimeImmutable $signedAt = null)
    {
        $this->signer = $signer === null || trim($signer) === '' ? null : trim($signer);
    }

    public function isKnown(): bool
    {
        return $this->signer !== null || $this->signedAt !== null;
    }

    public function describe(): string
    {
        $description = 'signature';
        if ($this->signer !== null) {
            $description .= ' de ' . $this->signer;
        }
        if ($this->signedAt !== null) {
            $description .= ' du ' . $this->signedAt->format('d/m/Y');
        }
        return $description;
    }
}
