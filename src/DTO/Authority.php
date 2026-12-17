<?php

declare(strict_types=1);

namespace S2low\DTO;

use InvalidArgumentException;
use S2low\Enum\AuthorityStatus;
use S2low\Exceptions\UnknownAuthorityStatusException;

final readonly class Authority
{
    public function __construct(
        public int $id,
        public ?string $name,
        public ?string $siren,
        private ?int $statusValue,
        public ?int $authorityGroupId,
        public AdministeringGroups $administeringGroups,
    ) {
        if ($id <= 0) {
            throw new InvalidArgumentException("Identifiant de collectivité invalide : $id");
        }
    }

    public static function fromRow(array $row): self
    {
        return new self(
            $row['id'],
            $row['name'],
            $row['siren'],
            $row['status'],
            $row['authority_group_id'],
            AdministeringGroups::fromAuthorityInfo($row),
        );
    }

    public function isActive(): bool
    {
        return $this->statusValue === AuthorityStatus::Enabled->value;
    }

    public function status(): AuthorityStatus
    {
        if ($this->statusValue === null) {
            throw UnknownAuthorityStatusException::of($this->id, null);
        }

        return AuthorityStatus::tryFrom($this->statusValue)
            ?? throw UnknownAuthorityStatusException::of($this->id, $this->statusValue);
    }
}
