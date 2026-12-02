<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class CommunityUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        public readonly int $id,
        private readonly string $handle,
        private string $password,
        private readonly bool $moderator,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->handle;
    }

    public function getRoles(): array
    {
        return $this->moderator ? ['ROLE_USER', 'ROLE_MODERATOR'] : ['ROLE_USER'];
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function isModerator(): bool
    {
        return $this->moderator;
    }

    public function replacePasswordHash(string $hash): void
    {
        $this->password = $hash;
    }

    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'handle' => $this->handle,
            'password' => hash('crc32c', $this->password),
            'moderator' => $this->moderator,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->handle = $data['handle'];
        $this->password = $data['password'];
        $this->moderator = $data['moderator'];
    }
}
