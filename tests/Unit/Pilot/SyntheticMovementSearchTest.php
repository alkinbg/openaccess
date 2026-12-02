<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pilot;

use App\Tests\Support\Pilot\SyntheticMovementSearch;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SyntheticMovementSearchTest extends TestCase
{
    #[DataProvider('movementCases')]
    public function testCandidateMovementSemantics(
        array $segments,
        array $transitions,
        string $start,
        string $finish,
        array $starts,
        array $finishes,
        ?int $expected,
    ): void {
        self::assertSame(
            $expected,
            new SyntheticMovementSearch()->distance($segments, $transitions, $start, $finish, $starts, $finishes),
        );
    }

    public static function movementCases(): iterable
    {
        $segments = [
            'first' => self::segment('A', 'J', 100),
            'second' => self::segment('J', 'B', 200),
        ];
        yield 'FE-08 missing turn' => [$segments, [], 'A', 'B', ['first'], ['second'], null];
        yield 'FE-08 unknown turn' => [$segments, ['first' => ['second' => null]], 'A', 'B', ['first'], ['second'], null];
        yield 'FE-08 forbidden turn' => [$segments, ['first' => ['second' => false]], 'A', 'B', ['first'], ['second'], null];
        yield 'FE-19 exact movement, lengths counted once' => [$segments, ['first' => ['second' => true]], 'A', 'B', ['first'], ['second'], 300];
        yield 'FE-16 missing start approach' => [$segments, ['first' => ['second' => true]], 'A', 'B', [], ['second'], null];
        yield 'FE-16 missing finish approach' => [$segments, ['first' => ['second' => true]], 'A', 'B', ['first'], [], null];

        $asymmetric = $segments + [
            'reverse-first' => self::segment('J', 'A', 100),
            'reverse-second' => self::segment('B', 'J', 200),
        ];
        yield 'FE-02 reverse turn not inferred' => [$asymmetric, ['first' => ['second' => true]], 'B', 'A', ['reverse-second'], ['reverse-first'], null];

        $parallel = [
            'narrow' => self::segment('A', 'J', 50, exit: false),
            'clear' => self::segment('A', 'J', 100),
            'second' => self::segment('J', 'B', 200),
        ];
        yield 'FE-01 same node, different approach constraints' => [
            $parallel, ['narrow' => ['second' => true], 'clear' => ['second' => true]],
            'A', 'B', ['narrow', 'clear'], ['second'], 300,
        ];
        $parallel['narrow'] = self::segment('A', 'J', 50);
        yield 'FE-20 cheaper arrival cannot erase more expensive eligible movement' => [
            $parallel, ['narrow' => ['second' => false], 'clear' => ['second' => true]],
            'A', 'B', ['narrow', 'clear'], ['second'], 300,
        ];

        yield 'FE-02 unknown entry cannot use positive exit' => [
            ['one' => self::segment('A', 'B', 100, entry: null)],
            [], 'A', 'B', ['one'], ['one'], null,
        ];
        yield 'FE-16 unknown exit cannot use positive entry' => [
            ['one' => self::segment('A', 'B', 100, exit: null)],
            [], 'A', 'B', ['one'], ['one'], null,
        ];
        yield 'FE-17 unknown segment does not trigger exploratory fallback' => [
            ['one' => self::segment('A', 'B', 100, permitted: null)],
            [], 'A', 'B', ['one'], ['one'], null,
        ];
        yield 'FE-09 separate junction identities remain disconnected' => [
            ['one' => self::segment('A', 'J-upper', 100), 'two' => self::segment('J-lower', 'B', 100)],
            [], 'A', 'B', ['one'], ['two'], null,
        ];
        yield 'FE-19 direct segment has no artificial transition length' => [
            ['one' => self::segment('A', 'B', 100)],
            [], 'A', 'B', ['one'], ['one'], 100,
        ];
    }

    public function testTransitionCannotConnectDistinctEndpointIdentities(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SyntheticMovementSearch()->distance(
            ['one' => self::segment('A', 'J-upper', 100), 'two' => self::segment('J-lower', 'B', 100)],
            ['one' => ['two' => true]], 'A', 'B', ['one'], ['two'],
        );
    }

    public function testDepartureAndArrivalMustBindToRequestedEndpoint(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SyntheticMovementSearch()->distance(
            ['one' => self::segment('A', 'B', 100)],
            [], 'X', 'B', ['one'], ['one'],
        );
    }

    public function testSearchTerminatesOnCycleWithoutAnEligibleFinish(): void
    {
        $segments = [
            'one' => self::segment('A', 'J', 100),
            'back' => self::segment('J', 'A', 100),
            'finish' => self::segment('J', 'B', 50),
        ];

        self::assertNull(new SyntheticMovementSearch()->distance(
            $segments, ['one' => ['back' => true], 'back' => ['one' => true]],
            'A', 'B', ['one'], ['finish'],
        ));
    }

    /** @return array{from: string, to: string, mm: int, segment: ?bool, entry: ?bool, exit: ?bool} */
    private static function segment(
        string $from,
        string $to,
        int $mm,
        ?bool $permitted = true,
        ?bool $entry = true,
        ?bool $exit = true,
    ): array {
        return ['from' => $from, 'to' => $to, 'mm' => $mm, 'segment' => $permitted, 'entry' => $entry, 'exit' => $exit];
    }
}
