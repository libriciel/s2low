<?php

declare(strict_types=1);

namespace S2low\Repository;

use Doctrine\DBAL\Connection;
use S2low\DTO\Authority;

final class AuthorityRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function findRow(int $authorityId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM authorities WHERE id = ?', [$authorityId]);

        return $row === false ? null : $row;
    }

    public function find(int $authorityId): ?Authority
    {
        $row = $this->findRow($authorityId);

        return $row === null ? null : Authority::fromRow($row);
    }
}
