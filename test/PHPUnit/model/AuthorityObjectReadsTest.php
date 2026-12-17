<?php

declare(strict_types=1);

use S2lowLegacy\Class\Authority;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Lib\SQLQuery;
use S2lowLegacy\Model\PastellPropertiesSQL;

final class AuthorityObjectReadsTest extends S2lowTestCase
{
    private const int AUTHORITY_ID = 1;
    private const int UNKNOWN_AUTHORITY_ID = 2147483000;
    private const string INIT_ERROR = "::init - Résultat incorrect pour l'initialisation de l'entité";

    public function testInitLoadsEveryFieldAsTheGenericReadOfDataObjectDid(): void
    {
        $this->sqlQuery()->query(
            "UPDATE authorities SET postal_code = '01000', new_notification = true,"
            . ' helios_do_not_verify_nom_fic_unicity = false, helios_use_passtrans = NULL, status = 1 WHERE id = ?',
            self::AUTHORITY_ID
        );
        $authority = new Authority();
        $authority->setId(self::AUTHORITY_ID);

        self::assertTrue($authority->init());

        self::assertSame($this->fieldsReadByTheGenericInit($authority), $this->fieldsOf($authority));
        self::assertSame(str_pad('01000', 20), $authority->get('postal_code'));
        self::assertTrue($authority->isActive());
    }

    public function testInitKeepsNullColumns(): void
    {
        $this->sqlQuery()->query(
            'UPDATE authorities SET status = NULL, authority_group_id = NULL, siren = NULL WHERE id = ?',
            self::AUTHORITY_ID
        );
        $authority = new Authority();
        $authority->setId(self::AUTHORITY_ID);

        self::assertTrue($authority->init());

        self::assertSame($this->fieldsReadByTheGenericInit($authority), $this->fieldsOf($authority));
        self::assertNull($authority->get('status'));
        self::assertFalse($authority->isActive());
    }

    public function testInitOfAnUnknownAuthorityFailsWithTheSameMessage(): void
    {
        $authority = new Authority();
        $authority->setId(self::UNKNOWN_AUTHORITY_ID);

        self::assertFalse($authority->init());
        self::assertSame(self::INIT_ERROR, $authority->getErrorMsg());
        self::assertNull($authority->get('name'));
    }

    public function testInitWithoutIdFails(): void
    {
        self::assertFalse((new Authority())->init());
    }

    public function testTheConstructorLoadsTheAuthorityAndItsModules(): void
    {
        $authority = new Authority(self::AUTHORITY_ID);

        self::assertSame('Bourg-en-Bresse', $authority->get('name'));
        self::assertSame([1 => true, 2 => true], $authority->getAuthorizedModules());
        self::assertTrue($authority->getModulePerm(1));
    }

    public function testTheConstructorOfAnUnknownAuthorityHasNoModule(): void
    {
        $authority = new Authority(self::UNKNOWN_AUTHORITY_ID);

        self::assertNull($authority->get('name'));
        self::assertSame([], $authority->getAuthorizedModules());
        self::assertFalse($authority->getModulePerm(1));
    }

    public function testPastellPropertiesOfAnUnknownAuthorityWarnAsBefore(): void
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });
        try {
            $properties = self::getContainer()->get(PastellPropertiesSQL::class)
                ->getPastellProperties(self::UNKNOWN_AUTHORITY_ID);
        } finally {
            restore_error_handler();
        }

        self::assertSame(array_fill(0, 4, 'Trying to access array offset on false'), $warnings);
        self::assertSame([null, null, null, null], [$properties->url, $properties->login, $properties->password, $properties->id_e]);
    }

    public function testPastellPropertiesReadTheAuthority(): void
    {
        $this->sqlQuery()->query(
            "UPDATE authorities SET pastell_url = 'https://pastell.invalid', pastell_login = 'login',"
            . " pastell_password = 'secret', pastell_id_e = 12 WHERE id = ?",
            self::AUTHORITY_ID
        );

        $properties = self::getContainer()->get(PastellPropertiesSQL::class)->getPastellProperties(self::AUTHORITY_ID);

        self::assertSame(
            ['https://pastell.invalid', 'login', 'secret', 12],
            [$properties->url, $properties->login, $properties->password, $properties->id_e]
        );
    }

    private function fieldsReadByTheGenericInit(Authority $authority): array
    {
        $fields = array_keys($this->dbFieldsOf($authority));
        $row = $this->sqlQuery()->queryOne(
            'SELECT ' . implode(', ', $fields) . ' FROM authorities WHERE id=?',
            self::AUTHORITY_ID
        );

        return array_map(Helpers::getFromBDD(...), $row);
    }

    private function fieldsOf(Authority $authority): array
    {
        $fields = [];
        foreach (array_keys($this->dbFieldsOf($authority)) as $field) {
            $fields[$field] = $authority->get($field);
        }

        return $fields;
    }

    private function dbFieldsOf(Authority $authority): array
    {
        return (new ReflectionProperty(Authority::class, 'dbFields'))->getValue($authority);
    }

    private function sqlQuery(): SQLQuery
    {
        return self::getContainer()->get(SQLQuery::class);
    }
}
