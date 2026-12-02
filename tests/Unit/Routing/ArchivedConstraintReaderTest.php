<?php

declare(strict_types=1);

namespace App\Tests\Unit\Routing;

use App\DTO\Routing\ObservationIndex;
use App\Enum\Routing\Constraint;
use App\Service\Routing\ArchivedConstraintReader;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArchivedConstraintReaderTest extends TestCase
{
    #[DataProvider('readings')]
    public function testConservativeArchiveNormalization(Constraint $constraint, array $tags, bool $reverse, int|string|null $value, bool $review): void
    {
        self::assertSame(['value' => $value, 'review' => $review], (new ArchivedConstraintReader())->read($constraint, $tags, $reverse));
    }

    public static function readings(): iterable
    {
        yield [Constraint::Access, ['access' => 'customers'], false, 'forbidden', false];
        yield [Constraint::Access, ['access' => 'private', 'foot' => 'yes'], false, 'allowed', false];
        yield [Constraint::Access, ['foot' => 'yes', 'access:conditional' => 'no @ (Mo)'], false, 'allowed', true];
        yield [Constraint::Access, ['foot' => 'yes;no'], false, null, true];
        yield [Constraint::Direction, ['oneway:foot' => 'yes'], false, 'allowed', false];
        yield [Constraint::Direction, ['oneway:foot' => 'yes'], true, 'forbidden', false];
        yield [Constraint::Direction, ['oneway:foot' => '-1'], false, 'forbidden', false];
        yield [Constraint::Direction, ['oneway:foot' => '-1'], true, 'allowed', false];
        yield [Constraint::Direction, ['oneway' => 'yes'], true, null, true];
        yield [Constraint::Direction, ['oneway:foot' => 'no', 'oneway' => 'yes'], true, 'allowed', false];
        yield [Constraint::Direction, [], false, null, false];
        yield [Constraint::Width, ['width' => '1.234 m'], false, 1234, false];
        yield [Constraint::Width, ['width' => '90cm'], false, null, false];
        yield [Constraint::Width, ['width' => '0'], false, null, true];
        yield [Constraint::KerbHeight, ['kerb' => 'lowered'], false, null, false];
        yield [Constraint::KerbHeight, ['kerb:height' => '0.025'], false, 25, false];
        yield [Constraint::KerbHeight, ['kerb:height' => '2'], false, null, true];
        yield [Constraint::Incline, ['incline' => '-4.5%'], true, 45, false];
        yield [Constraint::Incline, ['incline' => 'up'], false, null, false];
        yield [Constraint::Incline, ['incline' => '120%'], false, null, true];
        yield [Constraint::Steps, ['highway' => 'steps', 'ramp' => 'yes'], false, 1, false];
        yield [Constraint::Steps, ['highway' => 'footway'], false, null, false];
        yield [Constraint::Steps, ['highway' => 'steps', 'step_count' => '0'], false, 1, true];
        yield [Constraint::Wheelchair, ['wheelchair' => 'limited'], false, null, true];
        yield [Constraint::Barrier, ['barrier' => 'bollard'], false, null, true];
        yield [Constraint::Surface, ['surface' => 'sett'], false, 'other', false];
        yield [Constraint::Obstruction, [], false, null, false];
    }

    public function testObservationIndexPreservesExpiryAndReversesMeasuredGrade(): void
    {
        $at = new DateTimeImmutable('2026-12-02T12:00:00Z');
        $base = [
            'id' => str_repeat('a', 32), 'feature_id' => 'w1-0', 'attribute' => 'incline',
            'value_int' => 45, 'value_code' => null,
            'observed_at' => '2026-12-01T10:00:00Z', 'reviewed_at' => '2026-12-01T11:00:00Z',
            'expires_at' => '2026-12-03T10:00:00Z',
        ];
        $index = new ObservationIndex([
            $base,
            array_replace($base, ['id' => str_repeat('b', 32), 'attribute' => 'obstruction', 'value_int' => null, 'value_code' => 'present', 'expires_at' => '2026-12-02T10:00:00Z']),
            array_replace($base, ['id' => str_repeat('c', 32), 'attribute' => 'ramp', 'value_int' => null, 'value_code' => 'present']),
        ], $at);
        self::assertSame([45], $index->resolve(Constraint::Incline, 'w1-0', null, false)->reviewedValues);
        self::assertSame([-45], $index->resolve(Constraint::Incline, 'w1-0', null, false, true)->reviewedValues);
        $expired = $index->resolve(Constraint::Obstruction, 'w1-0', null, false);
        self::assertTrue($expired->expired);
        self::assertSame([], $expired->reviewedValues);
        self::assertCount(2, $expired->sources);
        self::assertSame([], $index->resolve(Constraint::Steps, 'w1-0', null, false)->reviewedValues);
    }
}
