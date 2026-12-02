<?php

declare(strict_types=1);

namespace App\Service\Community;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class CommunityMode
{
    public function __construct(
        #[Autowire('%kernel.environment%')] private string $environment,
        #[Autowire('%env(bool:OPENACCESS_COMMUNITY_ENABLED)%')] private bool $enabled,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled && in_array($this->environment, ['dev', 'test'], true);
    }
}
