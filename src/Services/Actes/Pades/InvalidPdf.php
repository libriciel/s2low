<?php

declare(strict_types=1);

namespace S2low\Services\Actes\Pades;

use InvalidArgumentException;

final class InvalidPdf
{
    public readonly array $failures;

    public function __construct(public readonly string $name, PadesFailure ...$failures)
    {
        if ($failures === []) {
            throw new InvalidArgumentException("Le PDF $name est déclaré en erreur sans aucune erreur");
        }
        $this->failures = array_values($failures);
    }

    public function describe(): string
    {
        $descriptions = [];
        foreach ($this->groupSignaturesByExplanation() as $explanation => $signatures) {
            $descriptions[] = $signatures === []
                ? $explanation
                : $explanation . ' (' . implode(', ', $signatures) . ')';
        }
        return $this->name . ' : ' . implode(' ; ', $descriptions);
    }

    private function groupSignaturesByExplanation(): array
    {
        $signaturesByExplanation = [];
        foreach ($this->failures as $failure) {
            $signaturesByExplanation[$failure->explanation()] ??= [];
            if ($failure->signature->isKnown()) {
                $signaturesByExplanation[$failure->explanation()][] = $failure->signature->describe();
            }
        }
        return $signaturesByExplanation;
    }
}
