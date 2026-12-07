<?php

declare(strict_types=1);

namespace S2low\Tests\Services\Actes\Pades;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use S2low\Enum\PadesFailureReason;
use S2low\Services\Actes\Pades\InvalidPdf;
use S2low\Services\Actes\Pades\PadesFailure;
use S2low\Services\Actes\Pades\PadesVerificationReport;
use S2low\Services\Actes\Pades\SignatureIdentity;

class PadesVerificationReportTest extends TestCase
{
    public function testDescribesEachInvalidPdfOnItsOwnLine(): void
    {
        $report = new PadesVerificationReport(
            4,
            new InvalidPdf('deliberation_alteree.pdf', $this->modifiedAfterSignature('LOPES_Celine', '2017-08-09')),
            new InvalidPdf('annexe_alteree.pdf', $this->modifiedAfterSignature('LOPES_Celine', '2017-08-09'))
        );

        $this->assertSame(
            "2 PDF sur 4 en erreur\n"
            . "- deliberation_alteree.pdf : document modifié après sa signature"
            . " (signature de LOPES_Celine du 09/08/2017)\n"
            . "- annexe_alteree.pdf : document modifié après sa signature (signature de LOPES_Celine du 09/08/2017)",
            $report->describe()
        );
    }

    public function testGroupsTheSignaturesOfAPdfByExplanation(): void
    {
        $report = new PadesVerificationReport(
            3,
            new InvalidPdf(
                'planning.pdf',
                new PadesFailure(
                    PadesFailureReason::CertificateOutsideValidityPeriod,
                    "La date de la signature n'entre pas dans la date de validité du certificat",
                    new SignatureIdentity('BERNARD Luc', $this->date('2026-10-20'))
                ),
                $this->modifiedAfterSignature('DocuSign, Inc.', '2026-10-14'),
                $this->modifiedAfterSignature('DocuSign, Inc.', '2026-10-09')
            )
        );

        $this->assertSame(
            "1 PDF sur 3 en erreur\n"
            . "- planning.pdf : certificat expiré ou pas encore valide à la date de signature"
            . " (signature de BERNARD Luc du 20/10/2026) ;"
            . " document modifié après sa signature"
            . " (signature de DocuSign, Inc. du 14/10/2026, signature de DocuSign, Inc. du 09/10/2026)",
            $report->describe()
        );
    }

    public function testDescribesAFailureOfTheWholePdfWithoutSignature(): void
    {
        $report = new PadesVerificationReport(
            1,
            new InvalidPdf(
                'mandat.pdf',
                new PadesFailure(PadesFailureReason::RewrittenAfterSigning, 'Signature data has been tampered with')
            )
        );

        $this->assertSame(
            "1 PDF sur 1 en erreur\n"
            . "- mandat.pdf : PDF réenregistré après sa signature (fusion, compression ou conversion),"
            . " ses signatures ne sont plus valables : déposez le fichier tel qu'il est sorti de l'outil de signature",
            $report->describe()
        );
    }

    public function testGivesTheTechnicalReasonWhenTheReasonIsUnknown(): void
    {
        $report = new PadesVerificationReport(
            1,
            new InvalidPdf('acte.pdf', new PadesFailure(PadesFailureReason::Unknown, 'unsupported certificate purpose'))
        );

        $this->assertSame("1 PDF sur 1 en erreur\n- acte.pdf : unsupported certificate purpose", $report->describe());
    }

    public function testRefusesAnInvalidPdfWithoutFailure(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new InvalidPdf('acte.pdf');
    }

    public function testRefusesMoreInvalidPdfsThanVerifiedPdfs(): void
    {
        $failure = new PadesFailure(PadesFailureReason::UnreadablePdf, 'Fichier pdf corrompu');

        $this->expectException(InvalidArgumentException::class);
        new PadesVerificationReport(1, new InvalidPdf('a.pdf', $failure), new InvalidPdf('b.pdf', $failure));
    }

    private function modifiedAfterSignature(string $signer, string $date): PadesFailure
    {
        return new PadesFailure(
            PadesFailureReason::DocumentModified,
            'Signed content does not match signature',
            new SignatureIdentity($signer, $this->date($date))
        );
    }

    private function date(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date . ' 10:00', new DateTimeZone('Europe/Paris'));
    }
}
