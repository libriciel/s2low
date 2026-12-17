<?php

declare(strict_types=1);

namespace S2low\Tests\Enum;

use PHPUnit\Framework\TestCase;
use S2low\Enum\HeliosStatus;
use ValueError;

final class HeliosStatusTest extends TestCase
{
    public function testHeliosStatusEnumHasExactlyTheseCases(): void
    {
        $cases = [];
        foreach (HeliosStatus::cases() as $case) {
            $cases[$case->name] = $case->value;
        }

        self::assertSame(
            [
                'ERREUR' => -1,
                'ANNULE' => 0,
                'POSTE' => 1,
                'EN_ATTENTE' => 2,
                'TRANSMIS' => 3,
                'ACQUITTE' => 4,
                'VALIDE' => 5,
                'REFUSE' => 6,
                'EN_TRAITEMENT' => 7,
                'INFORMATION_DISPONIBLE' => 8,
                'ENVOYE_AU_SAE' => 9,
                'ACCEPTE_PAR_SAE' => 10,
                'REFUSE_PAR_SAE' => 11,
                'ATTENTE_SIGNEE' => 13,
                'ATTENTE_POSTEE' => 14,
                'EN_ATTENTE_TRANSMISSION_SAE' => 19,
                'ERREUR_LORS_DE_L_ENVOI_SAE' => 20,
                'A_DETRUIRE' => 21,
                'DETRUITE' => 22,
                'ERREUR_SAE_DOCUMENTS_INDISPONIBLES' => 23,
                'TRANSMIS_SANS_ACK' => 24,
            ],
            $cases
        );
    }

    public function testHeliosStatusEnumHasCasesFor21And23(): void
    {
        self::assertSame(HeliosStatus::A_DETRUIRE, HeliosStatus::from(21));
        self::assertSame(HeliosStatus::ERREUR_SAE_DOCUMENTS_INDISPONIBLES, HeliosStatus::from(23));
    }

    public function testFromRejectsAValueOutsideTheEnum(): void
    {
        $this->expectException(ValueError::class);
        $this->expectExceptionMessage('12 is not a valid backing value for enum S2low\Enum\HeliosStatus');

        HeliosStatus::from(12);
    }

    public function testTheSaeWorkerArchivesFromFiveStatuses(): void
    {
        self::assertSame([8, 4, 6, 11, 20], HeliosStatus::valuesArchivableBySaeWorker());
    }

    public function testEachStatusOfTheSaeWorkerSetIsArchivableBySaeWorker(): void
    {
        $archivable = array_filter(HeliosStatus::cases(), fn (HeliosStatus $status): bool => $status->isArchivableBySaeWorker());

        self::assertSame([4, 6, 8, 11, 20], array_values(array_map(fn (HeliosStatus $status): int => $status->value, $archivable)));
    }

    public function testTheTransactionPageOffersManualSaeArchivingFromFourStatuses(): void
    {
        self::assertSame([8, 4, 11, 20], HeliosStatus::valuesOfferingManualSaeArchiving());
    }

    public function testTheTransactionListSelectsForSaeArchivingFromFourStatuses(): void
    {
        self::assertSame([4, 8, 11, 20], HeliosStatus::valuesSelectableForSaeArchiving());
    }

    public function testTheTransactionPageOffersRollbackToPostedFromFourStatuses(): void
    {
        self::assertSame([2, 3, -1, 7], HeliosStatus::valuesOfferingRollbackToPosted());
    }

    public function testTheInProgressFilterCoversFiveStatuses(): void
    {
        self::assertSame([1, 2, 3, 13, 14], HeliosStatus::valuesInProgress());
    }
}
