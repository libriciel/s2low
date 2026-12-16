<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\Enum\Module;
use S2low\Security\Voter\AdministrationAttribute;
use S2low\Security\Voter\ArchiveSendingRule;
use S2low\Security\Voter\Colleagues;
use S2low\Security\Voter\ModuleRights;
use S2low\Security\Voter\SaeAttribute;
use S2low\Security\Voter\SaeStatusChange;
use S2low\Security\Voter\SaeVoter;
use S2low\Security\Voter\TransactionScope;
use S2low\Security\Voter\TransactionToArchive;
use S2low\Security\Voter\TransactionVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class SaeVoterTest extends TestCase
{
    private const int CONNECTED_USER = 13;
    private const int USER_OF_ANOTHER_AUTHORITY = 51;
    private const int OTHER_AUTHORITY = 2;

    /**
     * @dataProvider rolesFacingSaeStatusChanges
     */
    public function testDecidesAccordingToTheAuthorityOfTheTransactionForAnArchivistAndToItsAuthorForAnAdministrator(
        TokenInterface $token,
        SaeStatusChange $change,
        int $expectedVote,
    ): void {
        $vote = $this->voter()->vote($token, $change, [SaeAttribute::ChangeStatus]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingSaeStatusChanges(): iterable
    {
        $expectations = [
            'avec accès au module' => [
                'SADM' => '111111', 'GADM' => '100111', 'ADM' => '100111', 'ARCH' => '101000', 'USER' => '000000', 'XXX' => '000000',
            ],
            'sans accès au module' => [
                'SADM' => '111111', 'GADM' => '100111', 'ADM' => '000001', 'ARCH' => '101000', 'USER' => '000000', 'XXX' => '000000',
            ],
        ];
        foreach ($expectations as $rightsName => $votesByRole) {
            $rights = $rightsName === 'avec accès au module'
                ? new ModuleRights(Module::HELIOS, true, true, true, 'RW')
                : new ModuleRights(Module::HELIOS, true, true, false, null);
            $changes = [
                'sa transaction' => SaeStatusChange::of(
                    ConnectedUser::OWN_AUTHORITY,
                    new TransactionScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY, $rights),
                ),
                "une transaction d'une autre collectivité" => SaeStatusChange::of(
                    self::OTHER_AUTHORITY,
                    new TransactionScope(self::USER_OF_ANOTHER_AUTHORITY, self::OTHER_AUTHORITY, $rights),
                ),
                "une transaction de sa collectivité déposée par un utilisateur d'une autre" => SaeStatusChange::of(
                    ConnectedUser::OWN_AUTHORITY,
                    new TransactionScope(self::USER_OF_ANOTHER_AUTHORITY, self::OTHER_AUTHORITY, $rights),
                ),
                "une transaction d'une autre collectivité qu'il a déposée" => SaeStatusChange::of(
                    self::OTHER_AUTHORITY,
                    new TransactionScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY, $rights),
                ),
                'une transaction sans collectivité' => SaeStatusChange::of(
                    null,
                    new TransactionScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY, $rights),
                ),
                'une transaction inconnue' => SaeStatusChange::ofUnknownTransaction(),
            ];
            foreach ($votesByRole as $role => $votes) {
                $index = 0;
                foreach ($changes as $changeName => $change) {
                    $expectedVote = $votes[$index++] === '1' ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                    yield "$rightsName, $role, $changeName" => [ConnectedUser::token($role, ConnectedUser::OWN_GROUP), $change, $expectedVote];
                }
            }
        }
    }

    /**
     * @dataProvider rolesFacingTransactionsToArchive
     */
    public function testAllowsTheAuthorASuperAdministratorOrAnAdministratorOfTheAuthorityToSendATransactionToArchive(
        TokenInterface $token,
        TransactionToArchive $transaction,
        int $expectedVote,
    ): void {
        $vote = $this->voter()->vote($token, $transaction, [SaeAttribute::SendToArchive]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingTransactionsToArchive(): iterable
    {
        $expectations = ['SADM' => '1111', 'GADM' => '1001', 'ADM' => '1101', 'USER' => '1001', 'ARCH' => '1001', 'XXX' => '1001'];
        $transactions = [
            'sa transaction' => new TransactionToArchive(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY),
            "une transaction d'un collègue" => new TransactionToArchive(20, ConnectedUser::OWN_AUTHORITY),
            "une transaction d'une autre collectivité" => new TransactionToArchive(self::USER_OF_ANOTHER_AUTHORITY, self::OTHER_AUTHORITY),
            "sa transaction rattachée à une autre collectivité" => new TransactionToArchive(self::CONNECTED_USER, self::OTHER_AUTHORITY),
        ];
        foreach ($expectations as $role => $votes) {
            $index = 0;
            foreach ($transactions as $transactionName => $transaction) {
                $expectedVote = $votes[$index++] === '1' ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                yield "$role, $transactionName" => [ConnectedUser::token($role, ConnectedUser::OWN_GROUP), $transaction, $expectedVote];
            }
        }
    }

    public function testDeniesASubjectThatIsNotATransactionToArchive(): void
    {
        $vote = $this->voter()->vote(ConnectedUser::token('SADM'), SaeStatusChange::ofUnknownTransaction(), [SaeAttribute::SendToArchive]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    public function testDeniesAnAnonymousUser(): void
    {
        $vote = $this->voter()->vote(ConnectedUser::anonymous(), SaeStatusChange::ofUnknownTransaction(), [SaeAttribute::ChangeStatus]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    public function testDeniesASubjectThatIsNotAStatusChange(): void
    {
        $vote = $this->voter()->vote(ConnectedUser::token('SADM'), self::CONNECTED_USER, [SaeAttribute::ChangeStatus]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    public function testAbstainsOnAnotherAttribute(): void
    {
        $vote = $this->voter()->vote(ConnectedUser::token('SADM'), null, [AdministrationAttribute::SuperAdmin]);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $vote);
    }

    private function voter(): SaeVoter
    {
        return new SaeVoter(new TransactionVoter(new class implements Colleagues {
            public function areColleagues(int $userId, int $otherUserId): bool
            {
                return false;
            }
        }), new ArchiveSendingRule());
    }
}
