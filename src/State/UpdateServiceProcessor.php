<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Service;
use App\Entity\User;
use App\Security\DataAccessService;
use App\Service\CatalogueService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class UpdateServiceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
        private readonly DataAccessService $dataAccess,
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

        if (!$data instanceof Service) {
            throw new \LogicException('Service invalide.');
        }

        if (
            !$user instanceof User
            || $user->getTypeUser() !== 'CONCIERGE'
            || !$user->getConcierge()
            || !$user->getConciergerie()
            || !$this->dataAccess->canAccess($user, $data)
        ) {
            throw new AccessDeniedException();
        }

        $tarif = $this->catalogueService->normaliserTarif(
            $data->getTypeTarification(),
            $data->getTarif()
        );

        $data->setNom(trim($data->getNom()));
        $data->setTarif($tarif);

        $this->em->flush();

        return $data;
    }
}