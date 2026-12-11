<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\CreateLocationInput;
use App\Entity\Locataire;
use App\Entity\Location;
use App\Entity\User;
use App\Repository\AppartementRepository;
use App\Security\DataAccessService;
use App\Service\LocationSchedule;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class CreateLocationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly AppartementRepository $apartments,
        private readonly DataAccessService $access,
        private readonly LocationSchedule $schedule,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Location
    {
        assert($data instanceof CreateLocationInput);
        $user = $this->security->getUser();
        $apartment = $this->apartments->find($data->appartementId);
        if (!$user instanceof User || !$apartment || !$this->access->canAccess($user, $apartment)) {
            throw new NotFoundHttpException('Appartement introuvable.');
        }

        $location = (new Location())->setAppartement($apartment)
            ->setDateDebut($data->dateDebut)->setDateFin($data->dateFin);
        if ($data->locataire !== null) {
            $name = trim($data->locataire->nom);
            $firstName = trim($data->locataire->prenom);
            $phone = trim($data->locataire->telephone);
            if ($name !== '' || $firstName !== '' || $phone !== '') {
                $location->setLocataire((new Locataire())->setNom($name)->setPrenom($firstName)->setTelephone($phone));
            }
        }

        return $this->schedule->save($location);
    }
}
