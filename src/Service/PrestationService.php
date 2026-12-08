<?php

namespace App\Service;

use App\Entity\Location;
use App\Entity\LocationService;
use App\Entity\Service;
use App\Entity\User;
use App\Enum\StatutPrestation;
use App\Enum\TypeTarification;
use App\Security\DataAccessService;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class PrestationService
{
    public function __construct(
        private readonly DataAccessService $dataAccess
    ) {
    }

    public function creer(
        User $user,
        Location $location,
        Service $service,
        int $quantite = 1
    ): LocationService {
        if (
            !$this->dataAccess->canAccess($user, $location)
            || !$this->dataAccess->canAccess($user, $service)
        ) {
            throw new AccessDeniedException();
        }

        if (!$service->isActif()) {
            throw new \DomainException(
                'Cette prestation est désactivée.'
            );
        }

        if ($quantite < 1) {
            throw new \InvalidArgumentException(
                'La quantité doit être supérieure à zéro.'
            );
        }

        $prestation = (new LocationService())
            ->setLocation($location)
            ->setService($service)
            ->setQuantite($quantite)
            ->setNomServiceApplique($service->getNom())
            ->setTypeTarificationApplique(
                $service->getTypeTarification()
            )
            ->setTarifUnitaireApplique(
                $service->getTarif()
            )
            ->setStatut(StatutPrestation::PREVUE)
            ->setCreePar($user)
            ->setDateCreation(new \DateTimeImmutable());

        $location->addService($prestation);

        return $prestation;
    }

    public function calculerMontant(
        LocationService $prestation,
        ?int $montantPersonnalise = null
    ): int {
        $tarif = $prestation->getTarifUnitaireApplique();
        $quantite = $prestation->getQuantite();
        $duree = $prestation->getDureeReelle();

        $montant = match ($prestation->getTypeTarificationApplique()) {
            TypeTarification::GRATUIT => 0,

            TypeTarification::UNITE =>
                $this->validerMontant($tarif) * $quantite,

            TypeTarification::HORAIRE =>
                intdiv(
                    $this->validerMontant($tarif)
                    * $this->validerDuree($duree) + 30,
                    60
                ),

            TypeTarification::PERSONNALISE =>
                $this->validerMontant($montantPersonnalise),
        };

        if ($montant > 2147483647) {
            throw new \InvalidArgumentException('Le montant dépasse la limite autorisée.');
        }

        return $montant;
    }

    public function realiser(
        User $user,
        LocationService $prestation,
        ?int $dureeReelle = null,
        ?int $montantPersonnalise = null
    ): LocationService {
        $this->verifierConcierge($user, $prestation);

        if ($prestation->getStatut() !== StatutPrestation::PREVUE) {
            throw new \DomainException(
                'Cette prestation ne peut plus être validée.'
            );
        }

        if ($dureeReelle !== null && $dureeReelle < 0) {
            throw new \InvalidArgumentException(
                'La durée ne peut pas être négative.'
            );
        }

        $mode = $prestation->getTypeTarificationApplique();
        if (($dureeReelle !== null && $mode !== TypeTarification::HORAIRE)
            || ($montantPersonnalise !== null && $mode !== TypeTarification::PERSONNALISE)) {
            throw new \InvalidArgumentException('Les paramètres ne correspondent pas au mode de tarification.');
        }

        $prestation->setDureeReelle($dureeReelle);

        $montant = $this->calculerMontant(
            $prestation,
            $montantPersonnalise
        );

        $prestation
            ->setMontantTotal($montant)
            ->setStatut(StatutPrestation::REALISEE)
            ->setDateRealisation(new \DateTimeImmutable())
            ->setRealisePar($user->getConcierge());

        return $prestation;
    }

    public function annuler(
        User $user,
        LocationService $prestation
    ): LocationService {
        $this->verifierConcierge($user, $prestation);

        if ($prestation->getStatut() !== StatutPrestation::PREVUE) {
            throw new \DomainException(
                'Seule une prestation prévue peut être annulée.'
            );
        }

        $prestation
            ->setStatut(StatutPrestation::ANNULEE)
            ->setAnnulePar($user)
            ->setDateAnnulation(new \DateTimeImmutable());

        return $prestation;
    }

    private function verifierConcierge(
        User $user,
        LocationService $prestation
    ): void {
        if (
            $user->getTypeUser() !== 'CONCIERGE'
            || !$user->getConcierge()
            || !$this->dataAccess->canAccess($user, $prestation)
        ) {
            throw new AccessDeniedException();
        }
    }

    private function validerMontant(?int $montant): int
    {
        if ($montant === null || $montant < 0) {
            throw new \InvalidArgumentException(
                'Le montant est absent ou invalide.'
            );
        }

        return $montant;
    }

    private function validerDuree(?int $duree): int
    {
        if ($duree === null || $duree < 0) {
            throw new \InvalidArgumentException(
                'La durée est absente ou invalide.'
            );
        }

        return $duree;
    }
}
