<?php

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Location;
use App\Entity\User;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

final class LocationExtension implements
    QueryCollectionExtensionInterface,
    QueryItemExtensionInterface
{
    public function __construct(
        private readonly Security $security
    ) {
    }

    public function applyToCollection(
        QueryBuilder $qb,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $this->addWhere($qb, $queryNameGenerator, $resourceClass);
    }

    public function applyToItem(
        QueryBuilder $qb,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        array $identifiers,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $this->addWhere($qb, $queryNameGenerator, $resourceClass);
    }

    private function addWhere(
        QueryBuilder $qb,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass
    ): void {
        if ($resourceClass !== Location::class) {
            return;
        }

        $user = $this->security->getUser();

        if (!$user instanceof User || !$user->getConciergerie()) {
            $qb->andWhere('1 = 0');
            return;
        }

        $rootAlias = $qb->getRootAliases()[0];

        $a = $queryNameGenerator->generateJoinAlias('appartement');
        $p = $queryNameGenerator->generateJoinAlias('proprietaire');
        $u = $queryNameGenerator->generateJoinAlias('user');
        $c = $queryNameGenerator->generateJoinAlias('conciergerie');

        $conciergerieParam = $queryNameGenerator
            ->generateParameterName('conciergerie');

        $qb->join($rootAlias . '.appartement', $a)
            ->join($a . '.proprietaire', $p)
            ->join($p . '.user', $u)
            ->join($u . '.conciergerie', $c)
            ->andWhere($c . ' = :' . $conciergerieParam)
            ->setParameter(
                $conciergerieParam,
                $user->getConciergerie()
            );

        switch ($user->getTypeUser()) {
            case 'CONCIERGE':
                break;

            case 'PROPRIETAIRE':
                $userParam = $queryNameGenerator
                    ->generateParameterName('currentUser');

                $qb->andWhere($u . ' = :' . $userParam)
                    ->setParameter($userParam, $user);
                break;

            default:
                $qb->andWhere('1 = 0');
                break;
        }
    }
}