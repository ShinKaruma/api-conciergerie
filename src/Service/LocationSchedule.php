<?php

namespace App\Service;

use App\Entity\Location;
use App\Repository\LocationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class LocationSchedule
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LocationRepository $locations,
    ) {
    }

    public function save(Location $location): Location
    {
        $start = $location->getDateDebut();
        $end = $location->getDateFin();
        $apartment = $location->getAppartement();
        if ($start === null || $end === null || $apartment === null) {
            throw new UnprocessableEntityHttpException('L’appartement et les dates sont obligatoires.');
        }

        $start = $this->normalize($start);
        $end = $this->normalize($end);
        if ($end <= $start) {
            throw new UnprocessableEntityHttpException('Le départ doit être postérieur à l’arrivée.');
        }

        return $this->em->wrapInTransaction(function () use ($location, $apartment, $start, $end): Location {
            // Serialize new bookings and rescheduling for the same apartment.
            $this->em->lock($apartment, LockMode::PESSIMISTIC_WRITE);
            if ($this->locations->overlaps($apartment, $start, $end, $location->getId())) {
                throw new ConflictHttpException('Une location occupe déjà cet appartement aux horaires indiqués.');
            }
            $location->setDateDebut($start)->setDateFin($end);
            $this->em->persist($location);

            return $location;
        });
    }

    private function normalize(\DateTimeInterface $date): \DateTime
    {
        $normalized = \DateTime::createFromInterface($date)->setTimezone(new \DateTimeZone(date_default_timezone_get()));

        return $normalized->setTime((int) $normalized->format('H'), (int) $normalized->format('i'), (int) $normalized->format('s'));
    }
}
