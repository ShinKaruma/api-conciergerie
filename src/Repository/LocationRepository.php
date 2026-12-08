<?php

namespace App\Repository;

use App\Entity\Appartement;
use App\Entity\Location;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\User;  
use DateTime;
use App\Security\DataAccessService;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;

/**
 * @extends ServiceEntityRepository<Location>
 */
class LocationRepository extends ServiceEntityRepository
{
    public function __construct(
    ManagerRegistry $registry,
    private readonly DataAccessService $dataAccess
    ) {
        parent::__construct($registry, Location::class);
    }

    public function findUpcomingForConciergerie(User $user): array
    {
        $qb = $this->createQueryBuilder('l');

        $this->dataAccess->restrictQuery(
            $qb,
            new QueryNameGenerator(),
            Location::class,
            $user
        );

        return $qb
            ->andWhere('l.dateFin >= :today')
            ->setParameter(
                'today',
                new \DateTimeImmutable('today')
            )
            ->orderBy('l.dateDebut', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function overlaps(Appartement $apartment, \DateTimeInterface $start, \DateTimeInterface $end, ?int $excluding): bool
    {
        $query = $this->createQueryBuilder('l')
            ->select('l.id')
            ->where('l.appartement = :apartment AND l.dateDebut < :end AND l.dateFin > :start')
            ->setParameter('apartment', $apartment)
            ->setParameter('end', $end)
            ->setParameter('start', $start)
            ->setMaxResults(1);
        if ($excluding !== null) {
            $query->andWhere('l.id <> :excluded')->setParameter('excluded', $excluding);
        }

        return $query->getQuery()->getOneOrNullResult() !== null;
    }

    public function findBetweenForConciergerie(
        User $user,
        DateTime $from,
        DateTime $to
    ): array {
        $qb = $this->createQueryBuilder('l');

        $this->dataAccess->restrictQuery(
            $qb,
            new QueryNameGenerator(),
            Location::class,
            $user
        );

        return $qb
            ->andWhere('l.dateDebut <= :to')
            ->andWhere('l.dateFin >= :from')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getResult();
    }

    //    /**
    //     * @return Location[] Returns an array of Location objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('l')
    //            ->andWhere('l.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('l.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Location
    //    {
    //        return $this->createQueryBuilder('l')
    //            ->andWhere('l.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
