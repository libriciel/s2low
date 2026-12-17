<?php

declare(strict_types=1);

namespace S2low\DTO;

use InvalidArgumentException;

final readonly class ActesStatusHistoryEntry
{
    private function __construct(
        private ?string $message,
        private ?string $fluxRetour,
        private ?string $date,
    ) {
        if ($fluxRetour === '') {
            throw new InvalidArgumentException("Un flux retour vide ne s'écrit pas : l'omettre");
        }
    }

    public static function writtenNow(?string $message): self
    {
        return new self($message, null, null);
    }

    public function withFluxRetour(string $fluxRetour): self
    {
        return new self($this->message, $fluxRetour, $this->date);
    }

    public function at(string $date): self
    {
        return new self($this->message, $this->fluxRetour, $date);
    }

    public function message(): ?string
    {
        return $this->message;
    }

    public function fluxRetour(): ?string
    {
        return $this->fluxRetour;
    }

    public function date(): ?string
    {
        return $this->date;
    }
}
