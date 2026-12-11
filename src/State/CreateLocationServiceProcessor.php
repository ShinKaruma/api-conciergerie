<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\CreateLocationServiceInput;
use App\Entity\LocationService;
use App\Entity\User;
use App\Repository\LocationRepository;
use App\Repository\ServiceRepository;
use App\Security\DataAccessService;
use App\Service\PrestationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CreateLocationServiceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
        private readonly LocationRepository $locationRepository,
        private readonly ServiceRepository $serviceRepository,
        private readonly DataAccessService $dataAccess,
        private readonly PrestationService $prestationService
    ) {
    }

    public function process(
        mixed $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = []
    ): LocationService {
        $user = $this->security->getUser();

        if (
            !$user instanceof User
            || !$user->getConciergerie()
            || !in_array(
                $user->getTypeUser(),
                ['CONCIERGE', 'PROPRIETAIRE'],
                true
            )
        ) {
            throw new AccessDeniedException();
        }

        if (!$data instanceof CreateLocationServiceInput) {
            throw new \LogicException('DTO invalide.');
        }

        $location = $this->locationRepository->find(
            $data->locationId
        );

        if (
            !$location
            || !$this->dataAccess->canAccess($user, $location)
        ) {
            throw new NotFoundHttpException(
                'Location introuvable.'
            );
        }

        $service = $this->serviceRepository->find(
            $data->serviceId
        );

        if (
            !$service
            || !$this->dataAccess->canAccess($user, $service)
        ) {
            throw new NotFoundHttpException(
                'Service introuvable.'
            );
        }

        try {
            $prestation = $this->prestationService->creer(
                $user,
                $location,
                $service,
                $data->quantite
            );
        } catch (\DomainException | \InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException(
                $e->getMessage(),
                $e
            );
        }

        $this->em->persist($prestation);
        $this->em->flush();

        return $prestation;
    }
}