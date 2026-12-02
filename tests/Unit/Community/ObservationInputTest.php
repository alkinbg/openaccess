<?php

declare(strict_types=1);

namespace App\Tests\Unit\Community;

use App\DTO\Community\ObservationInput;
use App\DTO\Community\ReviewInput;
use App\Enum\Community\ObservationAttribute;
use App\Service\Community\CommunityMode;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ObservationInputTest extends TestCase
{
    #[DataProvider('validValues')]
    public function testTypedValues(ObservationAttribute $attribute, string $raw, array $expected): void
    {
        self::assertSame($expected, $attribute->parse($raw));
    }

    public static function validValues(): iterable
    {
        yield [ObservationAttribute::Width, '1200', [1200, null]];
        yield [ObservationAttribute::KerbHeight, '0', [0, null]];
        yield [ObservationAttribute::Incline, '-4.5', [-45, null]];
        yield [ObservationAttribute::Incline, '3', [30, null]];
        yield [ObservationAttribute::Steps, '0', [0, null]];
        yield [ObservationAttribute::Surface, 'gravel', [null, 'gravel']];
        yield [ObservationAttribute::Ramp, 'absent', [null, 'absent']];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValues(ObservationAttribute $attribute, string $raw): void
    {
        $this->expectException(InvalidArgumentException::class);
        $attribute->parse($raw);
    }

    public static function invalidValues(): iterable
    {
        yield [ObservationAttribute::Width, '0'];
        yield [ObservationAttribute::Width, '12.3'];
        yield [ObservationAttribute::Width, '100001'];
        yield [ObservationAttribute::KerbHeight, '-1'];
        yield [ObservationAttribute::Incline, 'NaN'];
        yield [ObservationAttribute::Incline, '100.1'];
        yield [ObservationAttribute::Incline, '4.25'];
        yield [ObservationAttribute::Surface, 'unknown'];
        yield [ObservationAttribute::Ramp, 'yes'];
        yield [ObservationAttribute::Obstruction, ''];
    }

    public function testObstructionExpiryIsBasedOnObservationTime(): void
    {
        $input = ObservationInput::fromParameters([
            'request_key' => str_repeat('a', 32),
            'attribute' => 'obstruction',
            'value' => 'present',
            'observed_at' => '2026-12-01T10:00',
        ], 'point', new DateTimeImmutable('2026-12-02T12:00:00Z'));

        self::assertSame('2026-12-02T10:00:00+00:00', $input->expiresAt->format(DATE_ATOM));
        self::assertSame('present', $input->valueCode);
    }

    #[DataProvider('invalidInputs')]
    public function testInvalidReportInput(array $changes, string $category): void
    {
        $this->expectException(InvalidArgumentException::class);
        ObservationInput::fromParameters(array_replace([
            'request_key' => str_repeat('a', 32),
            'attribute' => 'kerb-height',
            'value' => '20',
            'observed_at' => '2026-12-01T10:00',
        ], $changes), $category, new DateTimeImmutable('2026-12-02T12:00:00Z'));
    }

    public static function invalidInputs(): iterable
    {
        yield [['observed_at' => '2026-12-03T10:00'], 'point'];
        yield [['observed_at' => '2026-02-30T10:00'], 'point'];
        yield [['observed_at' => '2025-11-01T10:00'], 'point'];
        yield [['value' => ['20']], 'point'];
        yield [['attribute' => 'width'], 'point'];
        yield [[], 'road_context'];
        yield [['request_key' => 'arbitrary'], 'point'];
        yield [['supersedes' => ['bad']], 'point'];
    }

    public function testPhotoPublicationRequiresExplicitReview(): void
    {
        $this->expectExceptionMessage('community.error.privacy');
        ReviewInput::fromParameters(['outcome' => 'approved', 'reason' => 'reviewed', 'photo_visibility' => 'redacted']);
    }

    public function testProductionCannotEnableSyntheticMode(): void
    {
        self::assertFalse((new CommunityMode('prod', true))->isEnabled());
        self::assertFalse((new CommunityMode('dev', false))->isEnabled());
        self::assertTrue((new CommunityMode('test', true))->isEnabled());
    }
}
