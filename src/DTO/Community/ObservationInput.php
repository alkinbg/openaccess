<?php

declare(strict_types=1);

namespace App\DTO\Community;

use App\Enum\Community\ObservationAttribute;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class ObservationInput
{
    private function __construct(
        public string $requestKey,
        public ObservationAttribute $attribute,
        public ?int $valueInt,
        public ?string $valueCode,
        public DateTimeImmutable $observedAt,
        public DateTimeImmutable $expiresAt,
        public ?string $supersedesId,
    ) {
    }

    public static function fromParameters(array $parameters, string $category, DateTimeImmutable $now): self
    {
        foreach (['request_key', 'attribute', 'value', 'observed_at'] as $name) {
            if (!isset($parameters[$name]) || !is_string($parameters[$name]) || strlen($parameters[$name]) > 64) {
                throw new InvalidArgumentException('community.error.fields');
            }
        }
        $attribute = ObservationAttribute::tryFrom($parameters['attribute']);
        if (!$attribute || !$attribute->appliesTo($category)) {
            throw new InvalidArgumentException('community.error.attribute');
        }
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $parameters['request_key'])) {
            throw new InvalidArgumentException('community.error.fields');
        }
        [$integer, $code] = $attribute->parse(trim($parameters['value']));
        if (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/D', $parameters['observed_at'])) {
            throw new InvalidArgumentException('community.error.date');
        }
        $observed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $parameters['observed_at'], new DateTimeZone('UTC'));
        if (!$observed || $observed->format('Y-m-d\TH:i') !== $parameters['observed_at']
            || $observed > $now || $observed < $now->modify('-365 days')) {
            throw new InvalidArgumentException('community.error.date');
        }
        $previous = $parameters['supersedes'] ?? '';
        if (!is_string($previous) || ($previous !== '' && !preg_match('/\A[a-f0-9]{32}\z/D', $previous))) {
            throw new InvalidArgumentException('community.error.correction');
        }

        return new self(
            $parameters['request_key'],
            $attribute,
            $integer,
            $code,
            $observed,
            $observed->modify('+'.$attribute->lifetimeDays().' days'),
            $previous === '' ? null : $previous,
        );
    }
}
