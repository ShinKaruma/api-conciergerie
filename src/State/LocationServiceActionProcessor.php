<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\LocationServiceActionInput;
use App\Entity\LocationService;
use App\Entity\User;
use App\Security\DataAccessService;
use App\Service\PrestationService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class LocationServiceActionProcessor implements ProcessorInterface
{
    public const REALISER = 'api_location_service_realiser';
    public const ANNULER = 'api_location_service_annuler';

    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
        private readonly DataAccessService $access,
        private readonly PrestationService $prestations,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): LocationService
    {
        assert($data instanceof LocationServiceActionInput);
        $user = $this->security->getUser();
        if (!$user instanceof User || $user->getTypeUser() !== 'CONCIERGE') {
            throw new AccessDeniedException();
        }

        return $this->em->wrapInTransaction(function () use ($data, $operation, $uriVariables, $user): LocationService {
            $id = filter_var($uriVariables['id'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 2147483647],
            ]);
            $prestation = $id === false ? null : $this->em->find(LocationService::class, $id, LockMode::PESSIMISTIC_WRITE);
            if ($prestation === null || !$this->access->canAccess($user, $prestation)) {
                throw new NotFoundHttpException('Prestation introuvable.');
            }

            try {
                if ($operation->getName() === self::REALISER) {
                    return $this->prestations->realiser($user, $prestation, $data->dureeReelle, $data->montantPersonnalise);
                }
                if ($operation->getName() === self::ANNULER) {
                    if ($data->dureeReelle !== null || $data->montantPersonnalise !== null) {
                        throw new \InvalidArgumentException('L’annulation ne prend ni durée ni montant.');
                    }

                    return $this->prestations->annuler($user, $prestation);
                }
                throw new \LogicException('Opération de prestation inconnue.');
            } catch (\DomainException $error) {
                throw new ConflictHttpException($error->getMessage(), $error);
            } catch (\InvalidArgumentException $error) {
                throw new UnprocessableEntityHttpException($error->getMessage(), $error);
            }
        });
    }
}
