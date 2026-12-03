<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pilot;

use App\Tests\Support\Pilot\SyntheticMovementSearch;
use PHPUnit\Framework\TestCase;

final class SyntheticMovementReferenceTest extends TestCase
{
    public function testSearchMatchesIndependentSimplePathEnumeration(): void
    {
        $nodes = ['A', 'B', 'C', 'D', 'E'];
        $search = new SyntheticMovementSearch();
        $reachable = 0;
        $unreachable = 0;
        for ($seed = 0; $seed < 8; ++$seed) {
            $segments = [];
            foreach ($nodes as $i => $from) {
                foreach ($nodes as $j => $to) {
                    if ($i === $j || ($i * 17 + $j * 31 + $seed * 13) % 7 >= 5) {
                        continue;
                    }
                    $case = ($i * 3 + $j * 5 + $seed) % 11;
                    $segments['e'.$i.'-'.$j] = [
                        'from' => $from, 'to' => $to, 'mm' => 100 * (1 + ($i + $j + $seed) % 3),
                        'segment' => $case === 0 ? null : true,
                        'entry' => $case === 1 ? false : true,
                        'exit' => $case === 2 ? null : true,
                    ];
                }
            }
            $segments['parallel'] = ['from' => 'A', 'to' => 'B', 'mm' => 100, 'segment' => true, 'entry' => true, 'exit' => true];
            $turns = [];
            foreach ($segments as $id => $segment) {
                foreach ($segments as $next => $candidate) {
                    if ($segment['to'] !== $candidate['from']) {
                        continue;
                    }
                    $case = crc32($seed.':'.$id.':'.$next) % 7;
                    if ($case !== 0) {
                        $turns[$id][$next] = match ($case) { 1 => false, 2 => null, default => true };
                    }
                }
            }
            foreach ($nodes as $start) {
                foreach ($nodes as $finish) {
                    if ($start === $finish) {
                        continue;
                    }
                    $starts = [];
                    $finishes = [];
                    foreach ($segments as $id => $segment) {
                        if ($segment['from'] === $start && crc32($seed.':start:'.$id) % 5 !== 0) {
                            $starts[] = $id;
                        }
                        if ($segment['to'] === $finish && crc32($seed.':finish:'.$id) % 5 !== 0) {
                            $finishes[] = $id;
                        }
                    }
                    $expected = $this->enumerate($segments, $turns, $starts, $finishes);
                    $expected === null ? ++$unreachable : ++$reachable;
                    self::assertSame($expected, $search->distance($segments, $turns, $start, $finish, $starts, $finishes), $seed.':'.$start.'->'.$finish);
                    self::assertSame($expected, $search->distance(array_reverse($segments, true), array_reverse($turns, true), $start, $finish, array_reverse($starts), array_reverse($finishes)));
                }
            }
        }
        self::assertGreaterThan(0, $reachable);
        self::assertGreaterThan(0, $unreachable);
    }

    /** Exhaustive simple state paths; independent of the search's relaxation/settling logic. */
    private function enumerate(array $segments, array $turns, array $starts, array $finishes): ?int
    {
        $best = null;
        $walk = function (string $id, array $visited, int $length) use (&$walk, &$best, $segments, $turns, $finishes): void {
            $segment = $segments[$id];
            if (in_array($id, $visited, true) || [$segment['segment'], $segment['entry'], $segment['exit']] !== [true, true, true]) {
                return;
            }
            $length += $segment['mm'];
            if ($best !== null && $length >= $best) {
                return;
            }
            if (in_array($id, $finishes, true)) {
                $best = $length;
                return;
            }
            foreach ($segments as $next => $candidate) {
                if ($candidate['from'] === $segment['to'] && ($turns[$id][$next] ?? null) === true) {
                    $walk($next, [...$visited, $id], $length);
                }
            }
        };
        foreach ($starts as $id) {
            $walk($id, [], 0);
        }

        return $best;
    }
}
