<?php

declare(strict_types=1);

namespace App\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** @implements UserProviderInterface<CommunityUser> */
final readonly class CommunityUserProvider implements UserProviderInterface, PasswordUpgraderInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function loadUserByIdentifier(string $identifier): CommunityUser
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT id, handle, password_hash, CASE WHEN is_moderator THEN 1 ELSE 0 END AS moderator
            FROM community_account
            WHERE handle = :handle AND disabled_at IS NULL
            SQL, ['handle' => $identifier]);

        if ($row === false) {
            $exception = new UserNotFoundException();
            $exception->setUserIdentifier($identifier);
            throw $exception;
        }

        return new CommunityUser((int) $row['id'], $row['handle'], $row['password_hash'], (int) $row['moderator'] === 1);
    }

    public function refreshUser(UserInterface $user): CommunityUser
    {
        if (!$user instanceof CommunityUser) {
            throw new UnsupportedUserException();
        }

        $refreshed = $this->loadUserByIdentifier($user->getUserIdentifier());
        if ($refreshed->id !== $user->id) {
            throw new UserNotFoundException();
        }

        return $refreshed;
    }

    public function supportsClass(string $class): bool
    {
        return $class === CommunityUser::class;
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof CommunityUser) {
            throw new UnsupportedUserException();
        }
        $updated = $this->connection->executeStatement(
            'UPDATE community_account SET password_hash = :hash WHERE id = :id AND password_hash = :previous AND disabled_at IS NULL',
            ['hash' => $newHashedPassword, 'id' => $user->id, 'previous' => $user->getPassword()],
        );
        if ($updated === 1) {
            $user->replacePasswordHash($newHashedPassword);
        }
    }
}
