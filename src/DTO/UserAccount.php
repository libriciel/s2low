<?php

declare(strict_types=1);

namespace S2low\DTO;

use InvalidArgumentException;
use S2low\Enum\UserRole;
use S2low\Enum\UserStatus;
use S2low\Exceptions\UnknownUserRoleException;
use S2low\Exceptions\UnknownUserStatusException;

final readonly class UserAccount
{
    public UserRole $role;

    public function __construct(
        public int $id,
        string $role,
        public int $authorityId,
        public ?int $authorityGroupId,
        public ?string $email,
        private ?int $statusValue,
    ) {
        if ($id <= 0) {
            throw new InvalidArgumentException("Identifiant d'utilisateur invalide : $id");
        }
        $this->role = UserRole::tryFrom($role) ?? throw UnknownUserRoleException::of($id, $role);
    }

    public static function fromRow(array $row): self
    {
        return new self(
            $row['id'],
            $row['role'],
            $row['authority_id'],
            $row['authority_group_id'],
            $row['email'],
            $row['status'],
        );
    }

    public function isEnabled(): bool
    {
        return $this->statusValue === UserStatus::Enabled->value;
    }

    public function status(): UserStatus
    {
        if ($this->statusValue === null) {
            throw UnknownUserStatusException::of($this->id, null);
        }

        return UserStatus::tryFrom($this->statusValue)
            ?? throw UnknownUserStatusException::of($this->id, $this->statusValue);
    }
}
