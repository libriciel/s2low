<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\Enum\UserRole;
use S2low\Security\Voter\ArchiveRequester;
use S2low\Security\Voter\ArchiveSendingRule;
use S2low\Security\Voter\TransactionToArchive;

final class ArchiveSendingRuleTest extends TestCase
{
    private const int REQUESTER = 13;
    private const int COLLEAGUE = 20;
    private const int USER_OF_ANOTHER_AUTHORITY = 51;
    private const int OWN_AUTHORITY = 1;
    private const int OTHER_AUTHORITY = 2;

    /**
     * @dataProvider requestersFacingTransactions
     */
    public function testAllowsTheAuthorASuperAdministratorOrAnAdministratorOfTheAuthorityOfTheTransaction(
        ArchiveRequester $requester,
        TransactionToArchive $transaction,
        bool $isAllowed,
    ): void {
        $allows = (new ArchiveSendingRule())->allows($requester, $transaction);

        static::assertSame($isAllowed, $allows);
    }

    public static function requestersFacingTransactions(): iterable
    {
        $expectations = ['SADM' => '111111', 'GADM' => '100100', 'ADM' => '110110', 'USER' => '100100', 'ARCH' => '100100', 'inconnu' => '100100'];
        $transactions = [
            'sa transaction' => new TransactionToArchive(self::REQUESTER, self::OWN_AUTHORITY),
            "la transaction d'un collègue" => new TransactionToArchive(self::COLLEAGUE, self::OWN_AUTHORITY),
            "une transaction d'une autre collectivité" => new TransactionToArchive(self::USER_OF_ANOTHER_AUTHORITY, self::OTHER_AUTHORITY),
            "sa transaction rattachée à une autre collectivité" => new TransactionToArchive(self::REQUESTER, self::OTHER_AUTHORITY),
            'une transaction sans auteur' => new TransactionToArchive(null, self::OWN_AUTHORITY),
            'une transaction sans collectivité' => new TransactionToArchive(self::COLLEAGUE, null),
        ];
        foreach ($expectations as $roleName => $allowed) {
            $requester = new ArchiveRequester(self::REQUESTER, UserRole::tryFrom($roleName), self::OWN_AUTHORITY);
            $index = 0;
            foreach ($transactions as $transactionName => $transaction) {
                yield "$roleName, $transactionName" => [$requester, $transaction, $allowed[$index++] === '1'];
            }
        }
    }

    public function testDeniesAnUnknownRequesterWhoIsNotTheAuthor(): void
    {
        $allows = (new ArchiveSendingRule())->allows(
            new ArchiveRequester(self::REQUESTER, null, null),
            new TransactionToArchive(self::COLLEAGUE, null),
        );

        static::assertFalse($allows);
    }
}
