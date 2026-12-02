<?php

declare(strict_types=1);

namespace App\Service\Community;

use App\Security\CommunityUser;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use InvalidArgumentException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class AccountProvisioner
{
    public function __construct(
        private Connection $connection,
        private UserPasswordHasherInterface $hasher,
        private CommunityMode $mode,
    ) {
    }

    public function create(string $handle, #[\SensitiveParameter] string $password, bool $moderator = false): int
    {
        if (!$this->mode->isEnabled()) {
            throw new InvalidArgumentException('Local community mode is disabled.');
        }
        if (!preg_match('/\A[a-z][a-z0-9_-]{2,39}\z/D', $handle)) {
            throw new InvalidArgumentException('Use a synthetic pseudonym of 3-40 lowercase ASCII characters.');
        }
        if (strlen($password) < 14 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new InvalidArgumentException('Password must contain 14-72 bytes, without null bytes.');
        }
        $hash = $this->hasher->hashPassword(new CommunityUser(0, $handle, '', $moderator), $password);

        try {
            return (int) $this->connection->fetchOne(
                'INSERT INTO community_account (handle, password_hash, is_moderator) VALUES (:handle, :hash, CAST(:moderator AS boolean)) RETURNING id',
                ['handle' => $handle, 'hash' => $hash, 'moderator' => $moderator ? 'true' : 'false'],
            );
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('This pseudonym is already in use.');
        }
    }
}
