<?php

declare(strict_types=1);

namespace S2low\Tests\Repository;

use S2low\DTO\Authority;
use S2low\Enum\AdministeredModule;
use S2low\Enum\AuthorityStatus;
use S2low\Exceptions\UnknownAuthorityStatusException;
use S2low\Repository\AuthorityRepository;
use S2lowLegacy\Lib\SQLQuery;
use S2lowTestCase;

final class AuthorityRepositoryTest extends S2lowTestCase
{
    private const int AUTHORITY_ID = 1;
    private const int UNKNOWN_AUTHORITY_ID = 2147483000;
    private const int GROUP_ID = 1;
    private const int OTHER_GROUP_ID = 2;
    private const int STATUS_OUTSIDE_THE_ENUM = 2;

    public function testFindRowReturnsTheRowTheLegacyQueryReturned(): void
    {
        self::assertSame($this->legacyRow(self::AUTHORITY_ID), $this->repository()->findRow(self::AUTHORITY_ID));
    }

    public function testFindRowKeepsNullColumns(): void
    {
        $this->sqlQuery()->query(
            'UPDATE authorities SET status = NULL, siren = NULL, authority_group_id = NULL, actes_group_id = NULL,'
            . ' helios_group_id = NULL, pastell_url = NULL WHERE id = ?',
            self::AUTHORITY_ID
        );

        $row = $this->repository()->findRow(self::AUTHORITY_ID);

        self::assertSame($this->legacyRow(self::AUTHORITY_ID), $row);
        self::assertNull($row['status']);
    }

    public function testFindRowOfAnUnknownAuthorityReturnsNull(): void
    {
        self::assertNull($this->repository()->findRow(self::UNKNOWN_AUTHORITY_ID));
    }

    public function testFindOfAnUnknownAuthorityReturnsNull(): void
    {
        self::assertNull($this->repository()->find(self::UNKNOWN_AUTHORITY_ID));
    }

    public function testFindReadsTheAuthority(): void
    {
        $this->sqlQuery()->query(
            'UPDATE authorities SET status = 1, authority_group_id = ?, actes_group_id = ?, helios_group_id = NULL WHERE id = ?',
            self::GROUP_ID,
            self::OTHER_GROUP_ID,
            self::AUTHORITY_ID
        );
        $legacyRow = $this->legacyRow(self::AUTHORITY_ID);

        $authority = $this->repository()->find(self::AUTHORITY_ID);

        self::assertSame(self::AUTHORITY_ID, $authority->id);
        self::assertSame($legacyRow['name'], $authority->name);
        self::assertSame($legacyRow['siren'], $authority->siren);
        self::assertSame(self::GROUP_ID, $authority->authorityGroupId);
        self::assertSame(self::OTHER_GROUP_ID, $authority->administeringGroups->groupIdFor(AdministeredModule::ACTES));
        self::assertFalse($authority->administeringGroups->isDesignatedFor(AdministeredModule::HELIOS));
        self::assertTrue($authority->isActive());
        self::assertSame(AuthorityStatus::Enabled, $authority->status());
    }

    public function testADisabledAuthorityIsNotActive(): void
    {
        $authority = $this->authorityWithStatus(0);

        self::assertFalse($authority->isActive());
        self::assertSame(AuthorityStatus::Disabled, $authority->status());
    }

    public function testAnAuthorityWithoutGroupHasNoAuthorityGroup(): void
    {
        $this->sqlQuery()->query('UPDATE authorities SET authority_group_id = NULL WHERE id = ?', self::AUTHORITY_ID);

        self::assertNull($this->repository()->find(self::AUTHORITY_ID)->authorityGroupId);
    }

    public function testAStatusOutsideTheEnumIsNotActiveAsInTheLegacyRules(): void
    {
        self::assertFalse($this->authorityWithStatus(self::STATUS_OUTSIDE_THE_ENUM)->isActive());
    }

    public function testANullStatusIsNotActiveAsInTheLegacyRules(): void
    {
        self::assertFalse($this->authorityWithStatus(null)->isActive());
    }

    public function testTheTypedStatusOfAValueOutsideTheEnumFailsWithTheAuthorityAndTheValue(): void
    {
        $authority = $this->authorityWithStatus(self::STATUS_OUTSIDE_THE_ENUM);

        $this->expectException(UnknownAuthorityStatusException::class);
        $this->expectExceptionMessage('Collectivité 1 : état 2 inconnu (authorities.status)');

        $authority->status();
    }

    public function testTheTypedStatusOfANullValueFailsWithTheAuthority(): void
    {
        $authority = $this->authorityWithStatus(null);

        $this->expectException(UnknownAuthorityStatusException::class);
        $this->expectExceptionMessage('Collectivité 1 : état absent (authorities.status)');

        $authority->status();
    }

    private function authorityWithStatus(?int $status): Authority
    {
        $this->sqlQuery()->query('UPDATE authorities SET status = ? WHERE id = ?', $status, self::AUTHORITY_ID);

        return $this->repository()->find(self::AUTHORITY_ID);
    }

    private function legacyRow(int $authorityId): array|false
    {
        return $this->sqlQuery()->queryOne('SELECT * FROM authorities WHERE id=?', $authorityId);
    }

    private function repository(): AuthorityRepository
    {
        return self::getContainer()->get(AuthorityRepository::class);
    }

    private function sqlQuery(): SQLQuery
    {
        return self::getContainer()->get(SQLQuery::class);
    }
}
