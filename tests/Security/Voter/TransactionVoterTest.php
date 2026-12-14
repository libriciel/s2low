<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\Enum\Module;
use S2low\Security\Voter\Colleagues;
use S2low\Security\Voter\ModuleRights;
use S2low\Security\Voter\TransactionAttribute;
use S2low\Security\Voter\TransactionScope;
use S2low\Security\Voter\TransactionVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class TransactionVoterTest extends TestCase
{
    private const int CONNECTED_USER = 13;
    private const int COLLEAGUE_OF_THE_SAME_AUTHORITY = 20;
    private const int STRANGER_OF_THE_SAME_AUTHORITY = 30;
    private const int COLLEAGUE_OF_ANOTHER_AUTHORITY = 21;
    private const int STRANGER_OF_ANOTHER_AUTHORITY = 31;
    private const int OTHER_AUTHORITY = 2;

    /**
     * @dataProvider rolesFacingTransactions
     */
    public function testDecidesAccordingToTheAuthorAndTheAuthorityOfTheTransaction(
        TransactionAttribute $attribute,
        TokenInterface $token,
        TransactionScope $transaction,
        int $expectedVote,
    ): void {
        $vote = $this->voter()->vote($token, $transaction, [$attribute]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingTransactions(): iterable
    {
        $expectations = [
            'View' => [
                'avec accès au module' => [
                    'SADM' => '111111', 'GADM' => '110100', 'ADM' => '111100', 'USER' => '110100', 'ARCH' => '111100', 'XXX' => '110100',
                ],
                'sans accès au module' => [
                    'SADM' => '111111', 'GADM' => '110100', 'ADM' => '010100', 'USER' => '010100', 'ARCH' => '111100', 'XXX' => '010100',
                ],
            ],
            'Write' => [
                'avec accès au module' => [
                    'SADM' => '111111', 'GADM' => '100000', 'ADM' => '111000', 'USER' => '100000', 'ARCH' => '100000', 'XXX' => '100000',
                ],
                'sans accès au module' => [
                    'SADM' => '111111', 'GADM' => '100000', 'ADM' => '000000', 'USER' => '000000', 'ARCH' => '000000', 'XXX' => '000000',
                ],
            ],
            'ViewAsAuthorOrAuthorityStaff' => [
                'sans accès au module' => [
                    'SADM' => '100000', 'GADM' => '100000', 'ADM' => '111000', 'USER' => '100000', 'ARCH' => '111000', 'XXX' => '100000',
                ],
            ],
            'DownloadStamp' => [
                'avec accès au module' => [
                    'SADM' => '111000', 'GADM' => '111000', 'ADM' => '111000', 'USER' => '100000', 'ARCH' => '100000', 'XXX' => '100000',
                ],
                'sans accès au module' => [
                    'SADM' => '111000', 'GADM' => '111000', 'ADM' => '111000', 'USER' => '000000', 'ARCH' => '000000', 'XXX' => '000000',
                ],
            ],
            'ViewStatusOfOwnAuthority' => [
                'avec accès au module' => [
                    'SADM' => '111000', 'GADM' => '111000', 'ADM' => '111000', 'USER' => '111000', 'ARCH' => '111000', 'XXX' => '111000',
                ],
                'sans accès au module' => [
                    'SADM' => '111000', 'GADM' => '111000', 'ADM' => '111111', 'USER' => '111111', 'ARCH' => '111111', 'XXX' => '111111',
                ],
            ],
        ];
        foreach ($expectations as $attributeName => $byRights) {
            foreach ($byRights as $rightsLabel => $byRole) {
                foreach ($byRole as $role => $grantedByTransaction) {
                    foreach (self::transactions(self::rightsFromLabel($rightsLabel)) as $index => [$label, $transaction]) {
                        $vote = $grantedByTransaction[$index] === '1' ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                        yield "$attributeName, $rightsLabel, $role, $label" => [
                            constant(TransactionAttribute::class . '::' . $attributeName),
                            self::token($role),
                            $transaction,
                            $vote,
                        ];
                    }
                }
            }
        }
    }

    /**
     * @dataProvider permissionsOfTheAuthor
     */
    public function testLetsTheAuthorManageTheTransactionWithTheRequiredPermission(
        TransactionAttribute $attribute,
        ?string $permission,
        int $expectedVote,
    ): void {
        $ownTransaction = new TransactionScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY, self::rights($permission));

        $vote = $this->voter()->vote(ConnectedUser::token('USER'), $ownTransaction, [$attribute]);

        static::assertSame($expectedVote, $vote);
    }

    public static function permissionsOfTheAuthor(): iterable
    {
        $grantedPermissions = [
            'DownloadStamp' => ['RO', 'RW', 'CS', 'TT', 'GRANT'],
            'Cancel' => ['RW', 'TT'],
            'Close' => ['RW', 'CS'],
        ];
        foreach ($grantedPermissions as $attributeName => $permissions) {
            foreach ([null, 'NONE', 'RO', 'RW', 'CS', 'TT', 'GRANT'] as $permission) {
                $vote = in_array($permission, $permissions, true) ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                yield $attributeName . ', ' . ($permission ?? 'aucun droit') => [
                    constant(TransactionAttribute::class . '::' . $attributeName),
                    $permission,
                    $vote,
                ];
            }
        }
    }

    /**
     * @dataProvider transactionsManagedByAnyAdministratorOfTheAuthority
     */
    public function testLetsAnyAdministratorOfTheAuthorityManageTheTransactionWithoutPermission(
        TransactionAttribute $attribute,
        string $role,
        int $expectedVote,
    ): void {
        $transactionOfAStranger = new TransactionScope(
            self::STRANGER_OF_THE_SAME_AUTHORITY,
            ConnectedUser::OWN_AUTHORITY,
            self::rightsNotGrantedToTheAuthority()
        );

        $vote = $this->voter()->vote(self::token($role), $transactionOfAStranger, [$attribute]);

        static::assertSame($expectedVote, $vote);
    }

    public static function transactionsManagedByAnyAdministratorOfTheAuthority(): iterable
    {
        foreach (['DownloadStamp', 'Cancel', 'Close'] as $attributeName) {
            foreach (['SADM' => 1, 'GADM' => 1, 'ADM' => 1, 'USER' => 0, 'ARCH' => 0, 'XXX' => 0] as $role => $granted) {
                yield "$attributeName, $role" => [
                    constant(TransactionAttribute::class . '::' . $attributeName),
                    $role,
                    $granted === 1 ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED,
                ];
            }
        }
    }

    public function testConsultsTheColleaguesOnlyWhenTheWritingIsRefused(): void
    {
        $colleagues = $this->colleagues();
        $voter = new TransactionVoter($colleagues);
        $ownTransaction = new TransactionScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY, self::rights('RO'));
        $transactionOfAnotherAuthority = new TransactionScope(self::STRANGER_OF_ANOTHER_AUTHORITY, self::OTHER_AUTHORITY, self::rights('RO'));

        $voter->vote(ConnectedUser::token('SADM'), $transactionOfAnotherAuthority, [TransactionAttribute::View]);
        $voter->vote(ConnectedUser::token('USER'), $ownTransaction, [TransactionAttribute::View]);
        $voter->vote(ConnectedUser::token('USER'), $transactionOfAnotherAuthority, [TransactionAttribute::View]);

        static::assertSame([[self::CONNECTED_USER, self::STRANGER_OF_ANOTHER_AUTHORITY]], $colleagues->consultedPairs);
    }

    public function testDoesNotConsultTheColleaguesOfAnUnknownAuthor(): void
    {
        $colleagues = $this->colleagues();
        $transactionOfAnUnknownAuthor = new TransactionScope(null, null, self::rights('RO'));

        $vote = (new TransactionVoter($colleagues))->vote(ConnectedUser::token('USER'), $transactionOfAnUnknownAuthor, [TransactionAttribute::View]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
        static::assertSame([], $colleagues->consultedPairs);
    }

    /**
     * @dataProvider everyTransactionAttribute
     */
    public function testRefusesWhenNobodyIsConnected(TransactionAttribute $attribute): void
    {
        $ownTransaction = new TransactionScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY, self::rights('RW'));

        $vote = $this->voter()->vote(ConnectedUser::anonymous(), $ownTransaction, [$attribute]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    /**
     * @dataProvider everyTransactionAttribute
     */
    public function testRefusesWithoutTransaction(TransactionAttribute $attribute): void
    {
        $vote = $this->voter()->vote(ConnectedUser::token('SADM'), null, [$attribute]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    public static function everyTransactionAttribute(): iterable
    {
        foreach (TransactionAttribute::cases() as $attribute) {
            yield $attribute->name => [$attribute];
        }
    }

    public function testAbstainsOnAnotherAttribute(): void
    {
        $ownTransaction = new TransactionScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY, self::rights('RW'));

        $vote = $this->voter()->vote(ConnectedUser::token('SADM'), $ownTransaction, ['ROLE_SADM']);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $vote);
    }

    private static function transactions(ModuleRights $rights): array
    {
        return [
            ['son propre acte', new TransactionScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY, $rights)],
            ['acte d\'un collègue de sa collectivité', new TransactionScope(self::COLLEAGUE_OF_THE_SAME_AUTHORITY, ConnectedUser::OWN_AUTHORITY, $rights)],
            ['acte d\'un autre utilisateur de sa collectivité', new TransactionScope(self::STRANGER_OF_THE_SAME_AUTHORITY, ConnectedUser::OWN_AUTHORITY, $rights)],
            ['acte d\'un collègue d\'une autre collectivité', new TransactionScope(self::COLLEAGUE_OF_ANOTHER_AUTHORITY, self::OTHER_AUTHORITY, $rights)],
            ['acte d\'une autre collectivité', new TransactionScope(self::STRANGER_OF_ANOTHER_AUTHORITY, self::OTHER_AUTHORITY, $rights)],
            ['propriétaire inexistant', new TransactionScope(null, null, $rights)],
        ];
    }

    private static function token(string $role): TokenInterface
    {
        return $role === 'GADM' ? ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP) : ConnectedUser::token($role);
    }

    private static function rights(?string $permission): ModuleRights
    {
        return new ModuleRights(Module::ACTES, true, true, true, $permission);
    }

    private static function rightsNotGrantedToTheAuthority(): ModuleRights
    {
        return new ModuleRights(Module::ACTES, true, true, false, null);
    }

    private static function rightsFromLabel(string $label): ModuleRights
    {
        return $label === 'avec accès au module' ? self::rights('RO') : self::rightsNotGrantedToTheAuthority();
    }

    private function voter(): TransactionVoter
    {
        return new TransactionVoter($this->colleagues());
    }

    private function colleagues(): Colleagues
    {
        return new class ([
            [self::CONNECTED_USER, self::COLLEAGUE_OF_THE_SAME_AUTHORITY],
            [self::CONNECTED_USER, self::COLLEAGUE_OF_ANOTHER_AUTHORITY],
        ]) implements Colleagues {
            public array $consultedPairs = [];

            public function __construct(private readonly array $colleaguePairs)
            {
            }

            public function areColleagues(int $userId, int $otherUserId): bool
            {
                $this->consultedPairs[] = [$userId, $otherUserId];

                return in_array([$userId, $otherUserId], $this->colleaguePairs, true);
            }
        };
    }
}
