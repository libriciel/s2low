<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\Security\Voter\LogsRequestAttribute;
use S2low\Security\Voter\LogsRequestVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class LogsRequestVoterTest extends TestCase
{
    private const int CONNECTED_USER_ID = 13;

    /**
     * @dataProvider requestersOfALogsRequest
     */
    public function testGrantsTheDownloadOfALogsRequestToItsRequesterOnly(
        TokenInterface $token,
        mixed $requesterId,
        int $expectedVote,
    ): void {
        $vote = (new LogsRequestVoter())->vote($token, $requesterId, [LogsRequestAttribute::Download]);

        static::assertSame($expectedVote, $vote);
    }

    public static function requestersOfALogsRequest(): iterable
    {
        $granted = VoterInterface::ACCESS_GRANTED;
        $denied = VoterInterface::ACCESS_DENIED;

        foreach (['SADM', 'GADM', 'ADM', 'USER', 'ARCH'] as $role) {
            yield "$role, sa demande" => [ConnectedUser::token($role), self::CONNECTED_USER_ID, $granted];
            yield "$role, la demande d'un autre" => [ConnectedUser::token($role), 14, $denied];
            yield "$role, une demande inconnue" => [ConnectedUser::token($role), null, $denied];
        }
        yield 'personne de connecté, une demande' => [ConnectedUser::anonymous(), self::CONNECTED_USER_ID, $denied];
    }

    public function testAbstainsOnAnotherAttribute(): void
    {
        $vote = (new LogsRequestVoter())->vote(ConnectedUser::token('SADM'), self::CONNECTED_USER_ID, ['ROLE_SADM']);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $vote);
    }
}
