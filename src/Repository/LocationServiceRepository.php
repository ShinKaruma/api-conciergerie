<?php

namespace App\Repository;

use App\Entity\LocationService;
use App\Enum\StatutPrestation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LocationService>
 */
class LocationServiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LocationService::class);
    }

    /** @param list<int> $locationIds @return array<int, int> */
    public function countPlannedForLocations(array $locationIds): array
    {
        if ($locationIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('prestation')
            ->select('IDENTITY(prestation.location) AS locationId', 'COUNT(prestation.id) AS serviceCount')
            ->andWhere('prestation.location IN (:locationIds)')
            ->andWhere('prestation.statut = :statut')
            ->setParameter('locationIds', $locationIds)
            ->setParameter('statut', StatutPrestation::PREVUE->value)
            ->groupBy('prestation.location')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['locationId']] = (int) $row['serviceCount'];
        }

        return $counts;
    }

//    /**
//     * @return LocationService[] Returns an array of LocationService objects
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

//    public function findOneBySomeField($value): ?LocationService
//    {
//        return $this->createQueryBuilder('l')
//            ->andWhere('l.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
