<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pilot;

use App\Tests\Support\Pilot\SyntheticGradePolicy;
use App\Tests\Support\Pilot\SyntheticNumericEvidence;
use App\Tests\Support\Pilot\SyntheticNumericPolicy;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SyntheticGradePolicyTest extends TestCase
{
    private const string AXIS = 'fixture:v1:segment-a:source-axis';

    #[DataProvider('cases')]
    public function testDirectionalGrade(array $overrides, ?bool $expected): void
    {
        $input = $overrides + [
            'axisTarget' => self::AXIS,
            'reverse' => false,
            'minimumGrade' => self::fact('minimum-longitudinal-grade', -20),
            'maximumGrade' => self::fact('maximum-longitudinal-grade', 60),
            'crossGrade' => self::fact('cross-grade', 10),
            'asOf' => new DateTimeImmutable('2026-12-03T12:00:00Z'),
            'maximumUphill' => 70,
            'maximumDownhill' => 30,
            'maximumCross' => 20,
        ];
        self::assertSame($expected, new SyntheticGradePolicy(new SyntheticNumericPolicy())->assess(...$input));
    }

    public static function cases(): iterable
    {
        yield 'FE-03 forward' => [[], true];
        yield 'FE-03 reverse downhill violation' => [['reverse' => true], false];
        yield 'reverse with exchanged limits' => [['reverse' => true, 'maximumUphill' => 30, 'maximumDownhill' => 70], true];
        yield 'reverse uphill violation' => [[
            'reverse' => true,
            'minimumGrade' => self::fact('minimum-longitudinal-grade', -80),
            'maximumGrade' => self::fact('maximum-longitudinal-grade', -10),
        ], false];
        yield 'FE-04 local maximum, not mean' => [['maximumGrade' => self::fact('maximum-longitudinal-grade', 90)], false];
        yield 'inclusive boundaries' => [[
            'minimumGrade' => self::fact('minimum-longitudinal-grade', -30),
            'maximumGrade' => self::fact('maximum-longitudinal-grade', 70),
            'crossGrade' => self::fact('cross-grade', -20),
        ], true];
        yield 'uphill uncertainty' => [['maximumGrade' => self::fact('maximum-longitudinal-grade', 70, 69, 71)], null];
        yield 'downhill uncertainty' => [['minimumGrade' => self::fact('minimum-longitudinal-grade', -30, -31, -29)], null];
        yield 'reverse uncertainty' => [['reverse' => true, 'maximumGrade' => self::fact('maximum-longitudinal-grade', 30, 29, 31)], null];
        yield 'FE-18 missing cross grade' => [['crossGrade' => null], null];
        yield 'cross grade positive violation' => [['crossGrade' => self::fact('cross-grade', 25)], false];
        yield 'cross grade negative violation' => [['crossGrade' => self::fact('cross-grade', -25)], false];
        yield 'cross grade uncertainty' => [['crossGrade' => self::fact('cross-grade', -20, -21, -19)], null];
        yield 'cross grade reverse uses same absolute limit' => [[
            'reverse' => true, 'maximumGrade' => self::fact('maximum-longitudinal-grade', 20),
            'crossGrade' => self::fact('cross-grade', -25),
        ], false];
        yield 'longitudinal cannot substitute cross grade' => [['crossGrade' => self::fact('maximum-longitudinal-grade', 10)], null];
        yield 'missing minimum' => [['minimumGrade' => null], null];
        yield 'missing maximum' => [['maximumGrade' => null], null];
        yield 'known grade violation despite unknown cross grade' => [['crossGrade' => null, 'maximumGrade' => self::fact('maximum-longitudinal-grade', 90)], false];
        yield 'known cross grade violation despite missing maximum' => [['maximumGrade' => null, 'crossGrade' => self::fact('cross-grade', 25)], false];
        yield 'reversed extrema' => [['minimumGrade' => self::fact('minimum-longitudinal-grade', 65)], null];
        yield 'different observed times' => [['maximumGrade' => self::fact('maximum-longitudinal-grade', 60, overrides: ['observedAt' => new DateTimeImmutable('2026-12-03T08:30:00Z')])], null];
        yield 'different methods' => [['maximumGrade' => self::fact('maximum-longitudinal-grade', 60, overrides: ['method' => 'different-fixture-method'])], null];
        yield 'different axis' => [['maximumGrade' => self::fact('maximum-longitudinal-grade', 60, overrides: ['target' => 'fixture:v2:segment-a:source-axis'])], null];
        yield 'partial extent' => [['maximumGrade' => self::fact('maximum-longitudinal-grade', 60, overrides: ['completeExtent' => false])], null];
        yield 'expired cross grade' => [['crossGrade' => self::fact('cross-grade', 10, overrides: ['expiresAt' => new DateTimeImmutable('2026-12-03T12:00:00Z')])], null];
        yield 'not independently reviewed' => [['maximumGrade' => self::fact('maximum-longitudinal-grade', 60, overrides: ['independentReview' => false])], null];
    }

    #[DataProvider('invalidCases')]
    public function testInvalidLimitsOrAxis(array $overrides): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SyntheticGradePolicy(new SyntheticNumericPolicy())->assess(...($overrides + [
            'axisTarget' => self::AXIS, 'reverse' => false,
            'minimumGrade' => null, 'maximumGrade' => null, 'crossGrade' => null,
            'asOf' => new DateTimeImmutable('2026-12-03T12:00:00Z'),
            'maximumUphill' => 70, 'maximumDownhill' => 30, 'maximumCross' => 20,
        ]));
    }

    public static function invalidCases(): iterable
    {
        yield 'negative uphill' => [['maximumUphill' => -1]];
        yield 'negative downhill' => [['maximumDownhill' => -1]];
        yield 'outside fixture range' => [['maximumCross' => 1001]];
        yield 'not an axis' => [['axisTarget' => 'fixture:v1:segment-a:forward']];
        yield 'not fictional' => [['axisTarget' => 'osm:segment-a:source-axis']];
    }

    private static function fact(string $attribute, int $value, ?int $lower = null, ?int $upper = null, array $overrides = []): SyntheticNumericEvidence
    {
        return new SyntheticNumericEvidence(...($overrides + [
            'target' => self::AXIS,
            'attribute' => $attribute,
            'unit' => 'percent-tenths',
            'value' => $value,
            'lower' => $lower ?? $value,
            'upper' => $upper ?? $value,
            'completeExtent' => true,
            'method' => 'fictional-instrument',
            'observedAt' => new DateTimeImmutable('2026-12-03T08:00:00Z'),
            'recordedAt' => new DateTimeImmutable('2026-12-03T09:00:00Z'),
            'reviewedAt' => new DateTimeImmutable('2026-12-03T10:00:00Z'),
            'expiresAt' => new DateTimeImmutable('2026-12-04T00:00:00Z'),
            'independentReview' => true,
        ]));
    }
}
