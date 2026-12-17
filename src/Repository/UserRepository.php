<?php

declare(strict_types=1);

namespace S2low\Repository;

use Doctrine\DBAL\Connection;
use S2low\DTO\UserAccount;
use S2low\Exceptions\UnknownUserException;

final class UserRepository
{
    public const string SECURITY_COLUMNS = 'id, email, login, password, role, authority_id, authority_group_id, status, certificate_hash, name, givenname, cert_not_after';
    public const string ACCOUNT_IN_USE = <<<SQL
        status = 1 AND (role = 'SADM' OR authority_id IN (
            SELECT authorities.id FROM authorities
            LEFT JOIN authority_groups ON authority_groups.id = authorities.authority_group_id
            WHERE authorities.status = 1
            AND (authorities.authority_group_id IS NULL OR authority_groups.status = 1)
        ))
        SQL;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function findRow(int $userId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM users WHERE id = ?', [$userId]);

        return $row === false ? null : $row;
    }

    public function find(int $userId): ?UserAccount
    {
        $row = $this->findRow($userId);

        return $row === null ? null : UserAccount::fromRow($row);
    }

    public function get(int $userId): UserAccount
    {
        return $this->find($userId) ?? throw UnknownUserException::of($userId);
    }

    public function findRowOfAccountInUse(int $userId): ?array
    {
        $sql = 'SELECT ' . self::SECURITY_COLUMNS . ' FROM users WHERE id = ? AND ' . self::ACCOUNT_IN_USE;
        $row = $this->connection->fetchAssociative($sql, [$userId]);

        return $row === false ? null : $row;
    }
}
