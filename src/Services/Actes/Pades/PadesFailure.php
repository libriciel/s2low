<?php

declare(strict_types=1);

namespace S2low\Services\Actes\Pades;

use S2low\Enum\PadesFailureReason;

final class PadesFailure
{
    public readonly string $technicalReason;

    public function __construct(
        public readonly PadesFailureReason $reason,
        string $technicalReason,
        public readonly SignatureIdentity $signature = new SignatureIdentity(),
    ) {
        $this->technicalReason = trim($technicalReason);
    }

    public function explanation(): string
    {
        return $this->reason->explanation($this->technicalReason);
    }
}
