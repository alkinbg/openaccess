<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pilot;

use App\Tests\Support\Pilot\SyntheticNumericEvidence;
use App\Tests\Support\Pilot\SyntheticNumericPolicy;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SyntheticNumericPolicyTest extends TestCase
{
    #[DataProvider('cases')]
    public function testCandidateNumericSemantics(array $overrides, array $request, ?bool $expected): void
    {
        $input = $request + [
            'target' => 'fixture:v1:segment-a:forward',
            'attribute' => 'minimum-width',
            'minimum' => 900,
            'maximum' => null,
            'asOf' => new DateTimeImmutable('2026-12-02T12:00:00Z'),
        ];
        self::assertSame($expected, new SyntheticNumericPolicy()->assess(self::evidence($overrides), ...$input));
    }

    public static function cases(): iterable
    {
        yield 'FE-06 inclusive minimum' => [[], [], true];
        yield 'FE-05 uncertainty straddles minimum' => [['lower' => 890], [], null];
        yield 'fully below minimum' => [['value' => 870, 'lower' => 860, 'upper' => 880], [], false];
        yield 'FE-07 incomplete extent' => [['completeExtent' => false], [], null];
        yield 'missing precision' => [['lower' => null, 'upper' => null], [], null];
        yield 'not measured' => [['value' => null, 'lower' => null, 'upper' => null], [], null];
        yield 'missing method' => [['method' => null], [], null];
        yield 'FE-10 changed fixture revision' => [[], ['target' => 'fixture:v2:segment-a:forward'], null];
        yield 'FE-02 reverse direction not inferred' => [[], ['target' => 'fixture:v1:segment-a:reverse'], null];
        yield 'FE-11 publication review only' => [['independentReview' => false], [], null];
        yield 'unreviewed' => [['reviewedAt' => null, 'independentReview' => false], [], null];
        yield 'FE-15 future review' => [['reviewedAt' => new DateTimeImmutable('2026-12-02T13:00:00Z')], [], null];
        yield 'FE-15 expiry equality' => [['expiresAt' => new DateTimeImmutable('2026-12-02T12:00:00Z')], [], null];
        yield 'expired' => [['expiresAt' => new DateTimeImmutable('2026-12-02T11:00:00Z')], [], null];
        yield 'wrong attribute' => [[], ['attribute' => 'kerb-height'], null];

        $kerb = ['attribute' => 'kerb-height', 'value' => 18, 'lower' => 16, 'upper' => 20];
        $kerbRequest = ['attribute' => 'kerb-height', 'minimum' => null, 'maximum' => 20];
        yield 'inclusive maximum' => [$kerb, $kerbRequest, true];
        yield 'uncertainty straddles maximum' => [['upper' => 21] + $kerb, $kerbRequest, null];
        yield 'fully above maximum' => [['value' => 65, 'lower' => 64, 'upper' => 66] + $kerb, $kerbRequest, false];

        $grade = ['attribute' => 'maximum-longitudinal-grade', 'unit' => 'percent-tenths', 'value' => 90, 'lower' => 89, 'upper' => 91];
        yield 'FE-04 local uphill maximum exceeds limit' => [$grade, ['attribute' => 'maximum-longitudinal-grade', 'minimum' => null, 'maximum' => 60], false];
        yield 'FE-18 longitudinal grade is not cross grade' => [$grade, ['attribute' => 'cross-grade', 'minimum' => -20, 'maximum' => 20], null];
        yield 'signed downhill exceeds lower limit' => [
            ['attribute' => 'minimum-longitudinal-grade', 'unit' => 'percent-tenths', 'value' => -60, 'lower' => -61, 'upper' => -59],
            ['attribute' => 'minimum-longitudinal-grade', 'minimum' => -30], false,
        ];
    }

    #[DataProvider('invalidCases')]
    public function testInvalidMeasurementIsRejected(array $overrides): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::evidence($overrides);
    }

    public static function invalidCases(): iterable
    {
        yield 'wrong unit' => [['unit' => 'percent-tenths']];
        yield 'lower above estimate' => [['lower' => 911]];
        yield 'upper below estimate' => [['upper' => 909]];
        yield 'partial interval' => [['upper' => null]];
        yield 'negative dimension' => [['value' => -1, 'lower' => -2, 'upper' => 0]];
        yield 'review before record' => [['reviewedAt' => new DateTimeImmutable('2026-12-02T09:30:00Z')]];
        yield 'independent review without instant' => [['reviewedAt' => null]];
        yield 'non-fictional target' => [['target' => 'osm:segment-a']];
    }

    private static function evidence(array $overrides): SyntheticNumericEvidence
    {
        return new SyntheticNumericEvidence(...($overrides + [
            'target' => 'fixture:v1:segment-a:forward',
            'attribute' => 'minimum-width',
            'unit' => 'mm',
            'value' => 910,
            'lower' => 900,
            'upper' => 920,
            'completeExtent' => true,
            'method' => 'fictional-instrument',
            'observedAt' => new DateTimeImmutable('2026-12-02T09:00:00Z'),
            'recordedAt' => new DateTimeImmutable('2026-12-02T10:00:00Z'),
            'reviewedAt' => new DateTimeImmutable('2026-12-02T11:00:00Z'),
            'expiresAt' => new DateTimeImmutable('2026-12-03T00:00:00Z'),
            'independentReview' => true,
        ]));
    }
}
