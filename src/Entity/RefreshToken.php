<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Gesdinet\JWTRefreshTokenBundle\Entity\RefreshToken as BaseRefreshToken;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'refresh_tokens')]
class RefreshToken extends BaseRefreshToken
{
    public static function createForUserWithTtl(string $refreshToken, UserInterface $user, int $ttl): RefreshTokenInterface
    {
        $token = parent::createForUserWithTtl($refreshToken, $user, $ttl);
        if ($user instanceof User) {
            $token->setUsername(self::identityFor($user));
        }

        return $token;
    }

    public static function identityFor(User $user): string
    {
        return $user->getId().':'.hash('sha256', $user->getPassword());
    }
}
