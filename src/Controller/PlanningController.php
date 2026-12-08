<?php

namespace App\Controller;

use App\Dto\PlanningDayDto;
use App\Dto\PlanningEventDto;
use App\Entity\Location;
use App\Repository\LocationRepository;
use App\Repository\LocationServiceRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;

class PlanningController extends AbstractController
{
    public function __construct(
        private Security $security,
        private LocationRepository $locationRepository,
        private LocationServiceRepository $locationServiceRepository,
    ) {}

    public function __invoke(): JsonResponse
    {
        $user = $this->security->getUser();
        $today = new \DateTimeImmutable('today');

        $locations = $this->locationRepository
            ->findUpcomingForConciergerie($user);
        $serviceCounts = $this->locationServiceRepository->countPlannedForLocations(
            array_map(static fn (Location $location): int => (int) $location->getId(), $locations)
        );

        $days = [];

        foreach ($locations as $location) {
            $plannedServices = $serviceCounts[$location->getId()] ?? 0;

            // ARRIVEE
            if ($location->getDateDebut() >= $today) {
                $this->addEvent(
                    $days,
                    $location->getDateDebut(),
                    $location,
                    'ARRIVEE',
                    $plannedServices
                );
            }

            // DEPART
            if ($location->getDateFin() >= $today) {
                $this->addEvent(
                    $days,
                    $location->getDateFin(),
                    $location,
                    'DEPART',
                    $plannedServices
                );
            }
        }

        ksort($days);

        return $this->json(
            array_values($days),
            200,
            [],
            ['groups' => ['planning:read']]
        );
    }

    private function addEvent(
        array &$days,
        \DateTimeInterface $date,
        Location $location,
        string $type,
        int $plannedServices
    ): void {
        $key = $date->format('Y-m-d');

        if (!isset($days[$key])) {
            $dayDto = new PlanningDayDto();
            $dayDto->date = $key;
            $days[$key] = $dayDto;
        }

        $event = new PlanningEventDto();
        $event->type = $type;
        $event->location = $location;
        $event->date = $date->format(\DateTimeInterface::ATOM);
        $event->nombreServicesPrevus = $plannedServices;

        $days[$key]->events[] = $event;
    }
}
