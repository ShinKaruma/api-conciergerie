<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Conciergerie;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final class AgencyCapacity
{
    public function __construct(private EntityManagerInterface $em) {}

    /** Caller holds a write lock on the agency. */
    public function hasPlace(Conciergerie $agency, ?int $except = null): bool
    {
        if ($agency->staffLimit === null) return true;
        $query = $this->em->createQueryBuilder()
            ->select('COUNT(u.id)')->from(User::class, 'u')
            ->where('u.conciergerie = :agency AND u.typeUser = :role')
            ->andWhere('(u.emailVerified = true OR u.registrationUntil > :now)')
            ->setParameter('agency', $agency)
            ->setParameter('role', 'CONCIERGE')
            ->setParameter('now', new \DateTimeImmutable(), Types::DATETIME_IMMUTABLE);
        if ($except !== null) $query->andWhere('u.id <> :except')->setParameter('except', $except);

        return (int) $query->getQuery()->getSingleScalarResult() < $agency->staffLimit;
    }
}
