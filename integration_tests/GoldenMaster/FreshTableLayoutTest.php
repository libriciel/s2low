<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use IntegrationTests\S2lowIntegrationTestCase;

final class FreshTableLayoutTest extends S2lowIntegrationTestCase
{
    private const int PAGE_SIZE_BYTES = 8192;

    public function testRowsWrittenBeforeAreReadInKeyOrder(): void
    {
        $this->createProbeTable();
        $this->sqlQuery->query("INSERT INTO layout_probe(id, name) VALUES (3, 'trois'), (1, 'un'), (2, 'deux')");

        (new FreshTableLayout($this->sqlQuery, ['layout_probe']))->restore();

        static::assertSame([1, 2, 3], $this->idsReadWithoutOrder('layout_probe'));
    }

    public function testSpaceTakenByRolledBackWritesIsGivenBack(): void
    {
        $this->createProbeTable();
        $this->sqlQuery->query('SAVEPOINT wide_rows');
        $this->sqlQuery->query("INSERT INTO layout_probe(id, name) SELECT id, repeat('x', 1000) FROM generate_series(1, 40) AS id");
        $this->sqlQuery->query('ROLLBACK TO SAVEPOINT wide_rows');
        $sizeBefore = $this->sizeOfProbeTableInBytes();

        (new FreshTableLayout($this->sqlQuery, ['layout_probe']))->restore();

        static::assertGreaterThan(self::PAGE_SIZE_BYTES, $sizeBefore);
        static::assertSame(0, $this->sizeOfProbeTableInBytes());
    }

    private function createProbeTable(): void
    {
        $this->sqlQuery->query('CREATE TABLE layout_probe (id integer PRIMARY KEY, name text NOT NULL)');
    }

    /**
     * @return list<int>
     */
    private function idsReadWithoutOrder(string $table): array
    {
        return array_map(intval(...), $this->sqlQuery->queryOneCol("SELECT id FROM $table"));
    }

    private function sizeOfProbeTableInBytes(): int
    {
        return (int)$this->sqlQuery->queryOne("SELECT pg_relation_size('layout_probe')");
    }
}
