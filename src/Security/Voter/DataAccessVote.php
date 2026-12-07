<?php

namespace App\Security\Voter;

use App\Entity\User;
use App\Security\DataAccessService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class DataAccessVoter extends Voter
{
    public const ACCESS = 'DATA_ACCESS';

    public function __construct(
        private readonly DataAccessService $dataAccess
    ) {
    }

    protected function supports(
        string $attribute,
        mixed $subject
    ): bool {
        return $attribute === self::ACCESS
            && is_object($subject);
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null
    ): bool {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        return $this->dataAccess->canAccess(
            $user,
            $subject
        );
    }
}