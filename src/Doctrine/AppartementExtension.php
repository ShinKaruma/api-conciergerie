<?php

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use App\Entity\User;
use App\Entity\Appartement;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

final class AppartementExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    private Security $security;

    public function __construct(Security $security)
    {
        $this->security = $security;
    }

    public function applyToCollection(
        QueryBuilder $qb,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?\ApiPlatform\Metadata\Operation $operation = null,
        array $context = []
    ): void {
        $this->addWhere($qb, $resourceClass);
    }

    public function applyToItem(
        QueryBuilder $qb,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        array $identifiers,
        ?\ApiPlatform\Metadata\Operation $operation = null,
        array $context = []
    ): void {
        $this->addWhere($qb, $resourceClass);
    }

    private function addWhere(QueryBuilder $qb, string $resourceClass): void
{
    if ($resourceClass !== Appartement::class) {
        return;
    }

    $user = $this->security->getUser();

    if (!$user instanceof User || !$user->getConciergerie()) {
        $qb->andWhere('1 = 0');
        return;
    }

    $rootAlias = $qb->getRootAliases()[0];

    $qb->join($rootAlias . '.proprietaire', 'p')
        ->join('p.user', 'u')
        ->join('u.conciergerie', 'c')
        ->andWhere('c = :conciergerie')
        ->setParameter(
            'conciergerie',
            $user->getConciergerie()
        );

    switch ($user->getTypeUser()) {
        case 'CONCIERGE':
            break;

        case 'PROPRIETAIRE':
            $qb->andWhere('u = :currentUser')
               ->setParameter('currentUser', $user);
            break;

        default:
            $qb->andWhere('1 = 0');
            break;
    }
}
}