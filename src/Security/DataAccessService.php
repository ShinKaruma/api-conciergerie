<?php

namespace App\Security;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use App\Entity\Appartement;
use App\Entity\Locataire;
use App\Entity\Location;
use App\Entity\LocationService;
use App\Entity\Proprietaire;
use App\Entity\User;
use App\Entity\Concierge;
use App\Entity\Conciergerie;
use App\Entity\Service;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final class DataAccessService
{
    private const OWNER_PATHS = [
        Concierge::class => ['user'],
        Conciergerie::class => [],
        User::class => [],
        Proprietaire::class => [
            'user',
        ],
        Appartement::class => [
            'proprietaire',
            'user',
        ],
        Location::class => [
            'appartement',
            'proprietaire',
            'user',
        ],
        LocationService::class => [
            'location',
            'appartement',
            'proprietaire',
            'user',
        ],
        Service::class => [],
        Locataire::class => [
            'appartement',
            'proprietaire',
            'user',
        ],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em
    ) {
    }

    public function supports(string $resourceClass): bool
    {
        return array_key_exists(
            $resourceClass,
            self::OWNER_PATHS
        );
    }

    public function restrictQuery(
        QueryBuilder $qb,
        QueryNameGeneratorInterface $generator,
        string $resourceClass,
        ?User $user
    ): void {
        if (
            !$this->supports($resourceClass)
            || !$user
            || !$user->getConciergerie()
            || !$user->getId()
            || !in_array(
                $user->getTypeUser(),
                ['CONCIERGE', 'PROPRIETAIRE'],
                true
            )
        ) {
            $qb->andWhere('1 = 0');
            return;
        }

        $alias = $qb->getRootAliases()[0];
        
        if ($resourceClass === Conciergerie::class) {
        $param = $generator->generateParameterName('structure');

        $qb->andWhere("$alias.id = :$param")
            ->setParameter(
                $param,
                $user->getConciergerie()->getId()
            );

        return;
        }

        if ($resourceClass === User::class) {
            $param = $generator->generateParameterName('self');

            $qb->andWhere("$alias.id = :$param")
                ->setParameter($param, $user->getId());

            return;
        }

        // Locataire ne possède pas de relation inverse
        // vers Location dans le mapping actuel.
        if ($resourceClass === Locataire::class) {
            $locationAlias = $generator
                ->generateJoinAlias('location');

            $qb->innerJoin(
                Location::class,
                $locationAlias,
                'WITH',
                "IDENTITY($locationAlias.locataire) = $alias.id"
            );

            $alias = $locationAlias;
        }

        // Remonter les relations jusqu'au compte propriétaire.
        foreach (self::OWNER_PATHS[$resourceClass] as $relation) {
            $joinAlias = $generator
                ->generateJoinAlias($relation);

            $qb->innerJoin(
                $alias . '.' . $relation,
                $joinAlias
            );

            $alias = $joinAlias;
        }

        $conciergerieParam = $generator
            ->generateParameterName('conciergerie');

        $qb->andWhere(
            "$alias.conciergerie = :$conciergerieParam"
        )->setParameter(
            $conciergerieParam,
            $user->getConciergerie()
        );

        // Un propriétaire ne consulte que ses données.
        if (
            $user->getTypeUser() === 'PROPRIETAIRE'
            && !in_array(
                $resourceClass,
                [Concierge::class, Service::class],
                true
            )
        ) {
            $userParam = $generator
                ->generateParameterName('currentUser');

            $qb->andWhere(
                "$alias.id = :$userParam"
            )->setParameter(
                $userParam,
                $user->getId()
            );
        }
    }

    public function getResourceClass(object $object): ?string
    {
        foreach (array_keys(self::OWNER_PATHS) as $class) {
            if ($object instanceof $class) {
                return $class;
            }
        }

        return null;
    }

    public function canAccess(?User $user, object $object): bool
    {
        $resourceClass = $this->getResourceClass($object);

        if (!$resourceClass || $object->getId() === null) {
            return false;
        }

        $qb = $this->em->createQueryBuilder()
            ->select('resource.id')
            ->from($resourceClass, 'resource')
            ->where('resource.id = :resourceId')
            ->setParameter('resourceId', $object->getId())
            ->setMaxResults(1);

        $this->restrictQuery(
            $qb,
            new QueryNameGenerator(),
            $resourceClass,
            $user
        );

        return $qb->getQuery()->getOneOrNullResult() !== null;
    }
}