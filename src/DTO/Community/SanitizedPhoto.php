<?php

declare(strict_types=1);

namespace App\DTO\Community;

final readonly class SanitizedPhoto
{
    public string $sha256;

    public function __construct(public string $content, public int $width, public int $height)
    {
        $this->sha256 = hash('sha256', $content);
    }
}
