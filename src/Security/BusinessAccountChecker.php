<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class BusinessAccountChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && $user->activationPending) {
            throw new \Symfony\Component\Security\Core\Exception\BadCredentialsException();
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
        if ($user instanceof User && !$user->emailVerified) {
            throw new CustomUserMessageAccountStatusException('EMAIL_VERIFICATION_REQUIRED');
        }
        if ($user instanceof User && $user->getConciergerie()?->commercialState === 'SUSPENDED') {
            throw new CustomUserMessageAccountStatusException('Compte indisponible.');
        }
    }
}
