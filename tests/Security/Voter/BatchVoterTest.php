<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\Security\Voter\AdministrationAttribute;
use S2low\Security\Voter\BatchAttribute;
use S2low\Security\Voter\BatchScope;
use S2low\Security\Voter\BatchVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class BatchVoterTest extends TestCase
{
    private const int CONNECTED_USER = 13;
    private const int COLLEAGUE_OF_THE_SAME_AUTHORITY = 20;
    private const int USER_OF_ANOTHER_AUTHORITY = 31;
    private const int UNKNOWN_USER = 99;
    private const int OTHER_AUTHORITY = 2;

    /**
     * @dataProvider rolesFacingBatches
     */
    public function testDecidesAccordingToTheOwnerOfTheBatchAndItsAuthority(
        BatchAttribute $attribute,
        TokenInterface $token,
        BatchScope $batch,
        int $expectedVote,
    ): void {
        $vote = (new BatchVoter())->vote($token, $batch, [$attribute]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingBatches(): iterable
    {
        $expectations = [
            'Manage' => ['SADM' => '11111', 'GADM' => '10000', 'ADM' => '11000', 'USER' => '10000', 'ARCH' => '10000', 'XXX' => '10000'],
            'ProcessFile' => ['SADM' => '10000', 'GADM' => '10000', 'ADM' => '11000', 'USER' => '10000', 'ARCH' => '10000', 'XXX' => '10000'],
        ];
        $batches = [
            'son propre lot' => new BatchScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY),
            "le lot d'un collègue de sa collectivité" => new BatchScope(self::COLLEAGUE_OF_THE_SAME_AUTHORITY, ConnectedUser::OWN_AUTHORITY),
            "le lot d'une autre collectivité" => new BatchScope(self::USER_OF_ANOTHER_AUTHORITY, self::OTHER_AUTHORITY),
            "le lot d'un utilisateur inexistant" => new BatchScope(self::UNKNOWN_USER, null),
            'un lot sans propriétaire' => new BatchScope(null, null),
        ];
        foreach ($expectations as $attributeName => $votesByRole) {
            foreach ($votesByRole as $role => $votes) {
                $index = 0;
                foreach ($batches as $batchName => $batch) {
                    $expectedVote = $votes[$index++] === '1' ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                    yield "$attributeName, $role, $batchName" => [
                        constant(BatchAttribute::class . '::' . $attributeName),
                        ConnectedUser::token($role, ConnectedUser::OWN_GROUP),
                        $batch,
                        $expectedVote,
                    ];
                }
            }
        }
    }

    /**
     * @dataProvider batchAttributes
     */
    public function testDeniesAnAnonymousUser(BatchAttribute $attribute): void
    {
        $vote = (new BatchVoter())->vote(ConnectedUser::anonymous(), new BatchScope(self::CONNECTED_USER, ConnectedUser::OWN_AUTHORITY), [$attribute]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    /**
     * @dataProvider batchAttributes
     */
    public function testDeniesASubjectThatIsNotABatch(BatchAttribute $attribute): void
    {
        $vote = (new BatchVoter())->vote(ConnectedUser::token('SADM'), self::CONNECTED_USER, [$attribute]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    public static function batchAttributes(): iterable
    {
        foreach (BatchAttribute::cases() as $attribute) {
            yield $attribute->name => [$attribute];
        }
    }

    public function testAbstainsOnAnotherAttribute(): void
    {
        $vote = (new BatchVoter())->vote(ConnectedUser::token('SADM'), null, [AdministrationAttribute::SuperAdmin]);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $vote);
    }
}
