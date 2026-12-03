<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pilot;

use App\Tests\Support\Pilot\SyntheticEvidenceHistory;
use App\Tests\Support\Pilot\SyntheticEvidenceRecord;
use App\Tests\Support\Pilot\SyntheticGradePolicy;
use App\Tests\Support\Pilot\SyntheticMovementSearch;
use App\Tests\Support\Pilot\SyntheticNumericEvidence;
use App\Tests\Support\Pilot\SyntheticNumericPolicy;
use App\Tests\Support\Pilot\SyntheticRouteExperiment;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SyntheticRouteExperimentTest extends TestCase
{
    #[DataProvider('cases')]
    public function testComposition(string $case, ?int $expected): void
    {
        $short = self::id('short');
        $first = self::id('first');
        $second = self::id('second');
        $segments = [
            $short => self::segment('short', 'A', 'B', 100),
            $first => self::segment('first', 'A', 'J', 150),
            $second => self::segment('second', 'J', 'B', 200),
        ];
        $turns = [$first => [$second => true]];
        $starts = [$short, $first];
        $finishes = [$short, $second];
        if ($case === 'missing-width') {
            array_shift($segments[$short]['records']);
        } elseif ($case === 'uncertain-width') {
            $segments[$short]['records'][0] = self::record($short, 'minimum-width', 910, 890, 930);
        } elseif ($case === 'expired-correction') {
            $segments[$short]['records'][] = self::record($short, 'minimum-width', 950, 940, 960, 'correction', $segments[$short]['records'][0]->id, '10:15', '12:00');
        } elseif ($case === 'conflicting-width') {
            $segments[$short]['records'][] = self::record($short, 'minimum-width', 1100, 1100, 1100, 'other');
        } elseif ($case === 'high-entry-kerb') {
            $segments[$short]['records'][1] = self::record($short.':entry', 'kerb-height', 60, 60, 60);
        } elseif ($case === 'unknown-exit') {
            $segments[$short]['exit'] = null;
        } elseif ($case === 'unknown-access') {
            $segments[$short]['access'] = null;
        } elseif ($case === 'missing-cross') {
            array_pop($segments[$short]['records']);
        } elseif ($case === 'ambiguous-grade-history') {
            $segments[$short]['records'][] = self::record($segments[$short]['axis'], 'cross-grade', 10, 10, 10, 'other');
        } elseif ($case === 'withdrawn-grade') {
            $segments[$short]['records'][5] = new SyntheticEvidenceRecord('fixture:withdrawn', $segments[$short]['records'][5]->evidence, withdrawnAt: self::time('12:00'));
        } elseif ($case === 'missing-turn') {
            $segments[$short]['access'] = false;
            $turns = [];
        } elseif ($case === 'missing-finish') {
            $finishes = [];
        } elseif ($case === 'missing-start') {
            $starts = [];
        }
        self::assertSame($expected, self::experiment()->distance($segments, $turns, 'A', 'B', $starts, $finishes, self::time('12:00'), 900, 20, 70, 30, 20));
    }

    public static function cases(): iterable
    {
        yield 'shortest eligible' => ['baseline', 100];
        foreach (['missing-width', 'uncertain-width', 'expired-correction', 'conflicting-width', 'high-entry-kerb', 'unknown-exit', 'unknown-access', 'missing-cross', 'ambiguous-grade-history', 'withdrawn-grade'] as $case) {
            yield $case => [$case, 350];
        }
        foreach (['missing-turn', 'missing-finish', 'missing-start'] as $case) {
            yield $case => [$case, null];
        }
    }

    public function testReverseGradeAndExactReverseEvidence(): void
    {
        $forward = self::id('hill');
        $reverse = self::id('hill', true);
        $segments = [$forward => self::segment('hill', 'A', 'B', 100), $reverse => self::segment('hill', 'A', 'B', 100, true)];
        $experiment = self::experiment();
        self::assertSame(100, $experiment->distance($segments, [], 'A', 'B', [$forward], [$forward], self::time('12:00'), 900, 20, 70, 30, 20));
        self::assertNull($experiment->distance($segments, [], 'B', 'A', [$reverse], [$reverse], self::time('12:00'), 900, 20, 70, 30, 20));
        self::assertSame(100, $experiment->distance($segments, [], 'B', 'A', [$reverse], [$reverse], self::time('12:00'), 900, 20, 30, 70, 20));
        $segments[$reverse]['records'][1] = $segments[$forward]['records'][1];
        $this->expectException(InvalidArgumentException::class);
        $experiment->distance($segments, [], 'B', 'A', [$reverse], [$reverse], self::time('12:00'), 900, 20, 30, 70, 20);
    }

    #[DataProvider('invalidBindings')]
    public function testRejectsMalformedRecordAssignment(string $case): void
    {
        $first = self::id('first');
        $second = self::id('second');
        $segments = [$first => self::segment('first', 'A', 'J', 100), $second => self::segment('second', 'J', 'B', 100)];
        if ($case === 'foreign-target') {
            $segments[$second]['records'][] = self::record($first, 'minimum-width', 500, 500, 500, 'contradiction');
        } elseif ($case === 'foreign-attribute') {
            $segments[$first]['records'][] = self::record($first, 'kerb-height', 60, 60, 60);
        } else {
            // Different target and payload with an ID already used by the first segment.
            $segments[$second]['records'][0] = new SyntheticEvidenceRecord(
                $segments[$first]['records'][0]->id, $segments[$second]['records'][0]->evidence,
            );
        }
        $this->expectException(InvalidArgumentException::class);
        self::experiment()->distance($segments, [$first => [$second => true]], 'A', 'B', [$first], [$second], self::time('12:00'), 900, 20, 70, 30, 20);
    }

    public static function invalidBindings(): iterable
    {
        yield 'misfiled contradiction cannot be ignored' => ['foreign-target'];
        yield 'attribute bound to wrong scope' => ['foreign-attribute'];
        yield 'same ID different record on another segment' => ['duplicate-id'];
    }

    public function testRejectsInconsistentSharedAxis(): void
    {
        $forward = self::id('hill');
        $reverse = self::id('hill', true);
        $segments = [$forward => self::segment('hill', 'A', 'B', 100), $reverse => self::segment('hill', 'A', 'B', 100, true)];
        array_pop($segments[$reverse]['records']);
        $this->expectException(InvalidArgumentException::class);
        self::experiment()->distance($segments, [], 'A', 'B', [$forward], [$forward], self::time('12:00'), 900, 20, 70, 30, 20);
    }

    private static function experiment(): SyntheticRouteExperiment
    {
        $policy = new SyntheticNumericPolicy();

        return new SyntheticRouteExperiment(new SyntheticEvidenceHistory($policy), new SyntheticGradePolicy($policy), new SyntheticMovementSearch());
    }

    private static function id(string $name, bool $reverse = false): string
    {
        return 'fixture:v1:'.$name.':source-axis'.($reverse ? ':reverse' : ':forward');
    }

    private static function segment(string $name, string $a, string $b, int $mm, bool $reverse = false): array
    {
        $axis = 'fixture:v1:'.$name.':source-axis';
        $id = self::id($name, $reverse);

        return [
            'axis' => $axis, 'a' => $a, 'b' => $b, 'reverse' => $reverse, 'mm' => $mm,
            'access' => true, 'entry' => true, 'exit' => true,
            'records' => [
                self::record($id, 'minimum-width', 1000, 1000, 1000),
                self::record($id.':entry', 'kerb-height', 10, 10, 10),
                self::record($id.':exit', 'kerb-height', 10, 10, 10),
                self::record($axis, 'minimum-longitudinal-grade', -20, -20, -20),
                self::record($axis, 'maximum-longitudinal-grade', 60, 60, 60),
                self::record($axis, 'cross-grade', 10, 10, 10),
            ],
        ];
    }

    private static function record(string $target, string $attribute, int $value, int $lower, int $upper, string $suffix = 'base', ?string $parent = null, string $recorded = '10:00', string $expires = '23:00'): SyntheticEvidenceRecord
    {
        $unit = in_array($attribute, ['minimum-width', 'kerb-height'], true) ? 'mm' : 'percent-tenths';
        $fact = new SyntheticNumericEvidence($target, $attribute, $unit, $value, $lower, $upper, true, 'fictional-instrument', self::time('09:00'), self::time($recorded), self::time('11:00'), self::time($expires), true);

        return new SyntheticEvidenceRecord($target.':'.$attribute.':'.$suffix, $fact, $parent);
    }

    private static function time(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-03T'.$time.':00Z');
    }
}
