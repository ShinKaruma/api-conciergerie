<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\CreateServiceInput;
use App\Entity\Service;
use App\Entity\User;
use App\Enum\TypeTarification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CreateServiceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $em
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
        $tarif = $data->tarif;

        if ($type === null) {
            throw new UnprocessableEntityHttpException(
                'Le type de tarification est obligatoire.'
            );
        }

        if (
            in_array(
                $type,
                [
                    TypeTarification::UNITE,
                    TypeTarification::HORAIRE
                ],
                true
            )
            && $tarif === null
        ) {
            throw new UnprocessableEntityHttpException(
                'Un tarif est obligatoire pour ce type de tarification.'
            );
        }

        if ($type === TypeTarification::GRATUIT) {
            $tarif = 0;
        }

        if ($type === TypeTarification::PERSONNALISE) {
            $tarif = null;
        }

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
