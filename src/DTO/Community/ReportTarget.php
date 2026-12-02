<?php

declare(strict_types=1);

namespace App\DTO\Community;

final readonly class ReportTarget
{
    public const string PATTERN = '(?:n[1-9][0-9]{0,18}|w[1-9][0-9]{0,18}-[0-9]{1,6})';

    public function __construct(
        public int $snapshotId,
        public string $featureId,
        public string $category,
        public ?string $nodeId,
        public ?string $wayId,
        public ?int $ordinal,
        public array $geometry,
    ) {
    }
}
