<?php

declare(strict_types=1);

namespace App\Service\Community;

use App\Enum\Community\ObservationAttribute;
use DateTimeImmutable;
use DateTimeZone;

final class ObservationPresenter
{
    /**
     * A deliberately allowlisted view. Account IDs, handles, request keys,
     * reviewer identity and private image content never leave the service.
     */
    public function present(array $row): array
    {
        $attribute = ObservationAttribute::from($row['attribute']);
        return [
            'id' => $row['id'],
            'feature_id' => $row['feature_id'],
            'source_snapshot_sha256' => $row['source_sha256'],
            'source' => 'community',
            'attribute' => $attribute->value,
            'value' => $attribute->displayValue($row['value_int'] === null ? null : (int) $row['value_int'], $row['value_code']),
            'unit' => $attribute->unit(),
            'method' => $attribute->method(),
            'direction' => $attribute === ObservationAttribute::Incline ? 'source-node-order' : null,
            'observed_at' => $this->utc($row['observed_at']),
            'expires_at' => $this->utc($row['expires_at']),
            'reviewed_at' => $row['reviewed_at'] === null ? null : $this->utc($row['reviewed_at']),
            'status' => $row['status'],
            'evidence_state' => $row['evidence_state'],
            'review_reason' => $row['review_reason'],
            'supersedes_id' => $row['supersedes_id'],
            'has_photo' => (int) $row['has_public_photo'] === 1,
            'field_verified' => false,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function many(array $rows): array
    {
        return array_map($this->present(...), $rows);
    }

    private function utc(string $value): string
    {
        return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
