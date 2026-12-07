<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\CreateServiceInput;
use App\Service\CatalogueService;
use App\Entity\Service;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CreateServiceProcessor implements ProcessorInterface
{
    public function __construct(
    private readonly Security $security,
    private readonly EntityManagerInterface $em,
    private readonly CatalogueService $catalogueService
    ) {
    }

    public function process(
        mixed $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = []
    ): Service {
        $user = $this->security->getUser();

        if (
            !$user instanceof User
            || $user->getTypeUser() !== 'CONCIERGE'
            || !$user->getConcierge()
            || !$user->getConciergerie()
        ) {
            throw new AccessDeniedException();
        }

        if (!$data instanceof CreateServiceInput) {
            throw new \LogicException('DTO invalide.');
        }

        $type = $data->typeTarification;

        if ($type === null) {
            throw new UnprocessableEntityHttpException(
                'Le type de tarification est obligatoire.'
            );
        }

        $tarif = $this->catalogueService->normaliserTarif(
            $type,
            $data->tarif
        );

        $service = (new Service())
            ->setConciergerie($user->getConciergerie())
            ->setNom(trim($data->nom))
            ->setDescription($data->description)
            ->setTypeTarification($type)
            ->setTarif($tarif)
            ->setDureeEstimee($data->dureeEstimee)
            ->setActif($data->actif);

        $this->em->persist($service);
        $this->em->flush();

        return $service;
    }
}
