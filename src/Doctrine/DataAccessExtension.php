<?php

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\User;
use App\Security\DataAccessService;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

final class DataAccessExtension implements
    QueryCollectionExtensionInterface,
    QueryItemExtensionInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly DataAccessService $dataAccess
    ) {
    }

    public function applyToCollection(
        QueryBuilder $qb,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $this->applyRestriction(
            $qb,
            $queryNameGenerator,
            $resourceClass
        );
    }

    public function applyToItem(
        QueryBuilder $qb,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        array $identifiers,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $this->applyRestriction(
            $qb,
            $queryNameGenerator,
            $resourceClass
        );
    }

    private function applyRestriction(
        QueryBuilder $qb,
        QueryNameGeneratorInterface $generator,
        string $resourceClass
    ): void {
        if (!$this->dataAccess->supports($resourceClass)) {
            return;
        }

        $user = $this->security->getUser();

        $this->dataAccess->restrictQuery(
            $qb,
            $generator,
            $resourceClass,
            $user instanceof User ? $user : null
        );
    }
}