<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\Enum\StatutPrestation;
use App\Enum\TypeTarification;
use App\Repository\LocationServiceRepository;
use App\Dto\CreateLocationServiceInput;
use App\Dto\LocationServiceActionInput;
use App\State\CreateLocationServiceProcessor;
use App\State\LocationServiceActionProcessor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: LocationServiceRepository::class)]
#[ApiResource(
    operations: [
        new Get(),
        new GetCollection(),
        new Post(
            security: "is_granted('ROLE_USER') and user.getTypeUser() in ['CONCIERGE', 'PROPRIETAIRE']",
            input: CreateLocationServiceInput::class,
            processor: CreateLocationServiceProcessor::class,
            denormalizationContext: [
                'allow_extra_attributes' => false
            ]
        ),
        new Post(
            uriTemplate: '/location_services/{id}/realiser',
            requirements: ['id' => '\d+'],
            status: 200,
            security: "is_granted('ROLE_USER') and user.getTypeUser() == 'CONCIERGE'",
            normalizationContext: ['groups' => ['location:detail']],
            denormalizationContext: ['allow_extra_attributes' => false],
            input: LocationServiceActionInput::class,
            read: false,
            name: LocationServiceActionProcessor::REALISER,
            processor: LocationServiceActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/location_services/{id}/annuler',
            requirements: ['id' => '\d+'],
            status: 200,
            security: "is_granted('ROLE_USER') and user.getTypeUser() == 'CONCIERGE'",
            normalizationContext: ['groups' => ['location:detail']],
            denormalizationContext: ['allow_extra_attributes' => false],
            input: LocationServiceActionInput::class,
            read: false,
            name: LocationServiceActionProcessor::ANNULER,
            processor: LocationServiceActionProcessor::class,
        ),
    ]
)]
class LocationService
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['location:detail'])]
    private ?int $id = null;

    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    #[Groups(['location:detail'])]
    private int $revision = 1;

    public function getRevision(): int
    {
        return $this->revision;
    }

    #[ORM\ManyToOne(inversedBy: 'services')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Location $location = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Service $service = null;

    #[ORM\Column]
    #[Groups(['location:detail'])]
    private int $quantite = 1;

    #[ORM\Column(length: 255)]
    #[Groups(['location:detail'])]
    private ?string $nomServiceApplique = null;

    #[ORM\Column(enumType: TypeTarification::class)]
    #[Groups(['location:detail'])]
    private TypeTarification $typeTarificationApplique
        = TypeTarification::UNITE;

    #[ORM\Column(nullable: true)]
    #[Groups(['location:detail'])]
    private ?int $tarifUnitaireApplique = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['location:detail'])]
    private ?int $montantTotal = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['location:detail'])]
    private ?int $dureeReelle = null;

    #[ORM\Column(enumType: StatutPrestation::class)]
    #[Groups(['location:detail'])]
    private StatutPrestation $statut
        = StatutPrestation::PREVUE;

    #[ORM\Column(
        type: Types::DATETIME_IMMUTABLE,
        nullable: true
    )]
    #[Groups(['location:detail'])]
    private ?\DateTimeImmutable $dateRealisation = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Concierge $realisePar = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $creePar = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateCreation = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $annulePar = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['location:detail'])]
    private ?\DateTimeImmutable $dateAnnulation = null;

    #[Groups(['location:detail'])]
    public function getRealiseParId(): ?int
    {
        return $this->realisePar?->getId();
    }

    #[Groups(['location:detail'])]
    public function getAnnuleParId(): ?int
    {
        return $this->annulePar?->getId();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLocation(): ?Location
    {
        return $this->location;
    }

    public function setLocation(
        ?Location $location
    ): static {
        $this->location = $location;
        return $this;
    }

    public function getService(): ?Service
    {
        return $this->service;
    }

    public function setService(
        ?Service $service
    ): static {
        $this->service = $service;
        return $this;
    }

    public function getQuantite(): int
    {
        return $this->quantite;
    }

    public function setQuantite(int $quantite): static
    {
        $this->quantite = $quantite;
        return $this;
    }

    public function getNomServiceApplique(): ?string
    {
        return $this->nomServiceApplique;
    }

    public function setNomServiceApplique(
        string $nom
    ): static {
        $this->nomServiceApplique = $nom;
        return $this;
    }

    public function getTypeTarificationApplique(): TypeTarification
    {
        return $this->typeTarificationApplique;
    }

    public function setTypeTarificationApplique(
        TypeTarification $type
    ): static {
        $this->typeTarificationApplique = $type;
        return $this;
    }

    public function getTarifUnitaireApplique(): ?int
    {
        return $this->tarifUnitaireApplique;
    }

    public function setTarifUnitaireApplique(
        ?int $tarif
    ): static {
        $this->tarifUnitaireApplique = $tarif;
        return $this;
    }

    public function getMontantTotal(): ?int
    {
        return $this->montantTotal;
    }

    public function setMontantTotal(
        ?int $montant
    ): static {
        $this->montantTotal = $montant;
        return $this;
    }

    public function getDureeReelle(): ?int
    {
        return $this->dureeReelle;
    }

    public function setDureeReelle(
        ?int $duree
    ): static {
        $this->dureeReelle = $duree;
        return $this;
    }

    public function getStatut(): StatutPrestation
    {
        return $this->statut;
    }

    public function setStatut(
        StatutPrestation $statut
    ): static {
        $this->statut = $statut;
        return $this;
    }

    public function getDateRealisation(): ?\DateTimeImmutable
    {
        return $this->dateRealisation;
    }

    public function setDateRealisation(
        ?\DateTimeImmutable $date
    ): static {
        $this->dateRealisation = $date;
        return $this;
    }

    public function getRealisePar(): ?Concierge
    {
        return $this->realisePar;
    }

    public function setRealisePar(
        ?Concierge $concierge
    ): static {
        $this->realisePar = $concierge;
        return $this;
    }

    public function getCreePar(): ?User
    {
        return $this->creePar;
    }

    public function setCreePar(?User $creePar): static
    {
        $this->creePar = $creePar;

        return $this;
    }

    public function getDateCreation(): ?\DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function setDateCreation(
        ?\DateTimeImmutable $dateCreation
    ): static {
        $this->dateCreation = $dateCreation;

        return $this;
    }

    public function getAnnulePar(): ?User
    {
        return $this->annulePar;
    }

    public function setAnnulePar(?User $annulePar): static
    {
        $this->annulePar = $annulePar;

        return $this;
    }

    public function getDateAnnulation(): ?\DateTimeImmutable
    {
        return $this->dateAnnulation;
    }

    public function setDateAnnulation(
        ?\DateTimeImmutable $dateAnnulation
    ): static {
        $this->dateAnnulation = $dateAnnulation;

        return $this;
    }
}
