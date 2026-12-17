<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use S2lowLegacy\Lib\SQLQuery;

// Une page qui lit une table sans ORDER BY la reçoit dans l'ordre physique des lignes. PostgreSQL réutilise les emplacements
// libérés par les écritures annulées des passages précédents : sans table neuve, cet ordre change d'un passage à l'autre.
final readonly class FreshTableLayout
{
    /**
     * @param list<string> $tables
     */
    public function __construct(private SQLQuery $sqlQuery, private array $tables)
    {
    }

    public function restore(): void
    {
        foreach ($this->tables as $table) {
            $this->sqlQuery->query(sprintf('CLUSTER %1$s USING %1$s_pkey', $table));
        }
    }
}
