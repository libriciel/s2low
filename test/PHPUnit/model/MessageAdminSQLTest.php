<?php

use S2lowLegacy\Model\MessageAdminSQL;

class MessageAdminSQLTest extends S2lowTestCase
{
    private const int AUTHOR_ID = 13;

    private MessageAdminSQL $messageAdminSQL;

    protected function setUp(): void
    {
        parent::setUp();

        $this->messageAdminSQL = new MessageAdminSQL($this->getSQLQuery(), '/tmp/');
    }

    public function testNoMessageIsPublishedWhenNoneWasPublished(): void
    {
        $this->insertMessage(isPublished: false, isWithdrawn: false);

        self::assertNull($this->messageAdminSQL->getPublishedMessage()->message_id);
        self::assertFalse($this->messageAdminSQL->getMessages());
    }

    public function testThePublishedMessageIsTheOneNotWithdrawn(): void
    {
        $this->insertMessage(isPublished: true, isWithdrawn: true);
        $publishedId = $this->insertMessage(isPublished: true, isWithdrawn: false);

        self::assertSame($publishedId, $this->messageAdminSQL->getPublishedMessage()->message_id);
        self::assertSame($publishedId, $this->messageAdminSQL->getMessages()['id']);
    }

    private function insertMessage(bool $isPublished, bool $isWithdrawn): int
    {
        return $this->getSQLQuery()->queryOne(
            'INSERT INTO message_admin(titre, message, niveau, user_id, is_publie, is_retire) '
            . "VALUES ('Titre', 'Texte', 3, ?, ?, ?) RETURNING id",
            self::AUTHOR_ID,
            $isPublished ? 't' : 'f',
            $isWithdrawn ? 't' : 'f'
        );
    }
}
