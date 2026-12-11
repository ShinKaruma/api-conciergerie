<?php

namespace App\Security;

use App\Entity\RefreshToken;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** @implements UserProviderInterface<User> */
final class AccountRefreshUserProvider implements UserProviderInterface
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function loadUserByIdentifier(string $identifier): User
    {
        $user = preg_match('/^([1-9][0-9]*):[a-f0-9]{64}$/D', $identifier, $match)
            ? $this->users->find((int) $match[1]) : null;
        if ($user === null || !$user->emailVerified || $user->getConciergerie()?->commercialState === 'SUSPENDED' || !hash_equals(RefreshToken::identityFor($user), $identifier)) {
            throw new UserNotFoundException();
        }

        return $user;
    }

    public function refreshUser(UserInterface $user): User
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException();
        }

        return $this->loadUserByIdentifier(RefreshToken::identityFor($user));
    }

    public function supportsClass(string $class): bool
    {
        return is_a($class, User::class, true);
    }
}
