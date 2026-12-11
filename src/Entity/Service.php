<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Enum\TypeTarification;
use App\Repository\ServiceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Patch;
use App\State\UpdateServiceProcessor;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use App\Dto\CreateServiceInput;
use App\State\CreateServiceProcessor;

#[ORM\Entity(repositoryClass: ServiceRepository::class)]
#[ApiResource(
    operations: [
        new Get(),
        new GetCollection(),
        new Post(
            security: "is_granted('ROLE_USER') and user.getTypeUser() == 'CONCIERGE'",
            input: CreateServiceInput::class,
            processor: CreateServiceProcessor::class,
            denormalizationContext: [
                'allow_extra_attributes' => false
            ]
        ),
        new Patch(
            security: "is_granted('ROLE_USER') and user.getTypeUser() == 'CONCIERGE' and is_granted('DATA_ACCESS', object)",
            inputFormats: [
                'json' => ['application/merge-patch+json']
            ],
            processor: UpdateServiceProcessor::class,
            denormalizationContext: [
                'groups' => ['service:patch'],
                'allow_extra_attributes' => false
            ]
        )
    ]
)]
class Service
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]

    private int $revision = 1;

    public function getRevision(): int
    {
        return $this->revision;
    }

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Conciergerie $conciergerie = null;

    #[ORM\Column(length: 255)]
    #[Groups(['service:patch'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    private ?string $nom = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['service:patch'])]
    private ?string $description = null;

    #[ORM\Column(enumType: TypeTarification::class)]
    #[Groups(['service:patch'])]
    private TypeTarification $typeTarification = TypeTarification::UNITE;

    #[ORM\Column(nullable: true)]
    #[Groups(['service:patch'])]
    #[Assert\Range(min: 0, max: 2147483647)]
    private ?int $tarif = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['service:patch'])]
    #[Assert\Range(min: 1, max: 2147483647)]
    private ?int $dureeEstimee = null;

    #[ORM\Column]
    #[Groups(['service:patch'])]
    private bool $actif = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConciergerie(): ?Conciergerie
    {
        return $this->conciergerie;
    }

    public function setConciergerie(
        Conciergerie $conciergerie
    ): static {
        $this->conciergerie = $conciergerie;
        return $this;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(
        ?string $description
    ): static {
        $this->description = $description;
        return $this;
    }

    public function getTypeTarification(): TypeTarification
    {
        return $this->typeTarification;
    }

    public function setTypeTarification(
        TypeTarification $typeTarification
    ): static {
        $this->typeTarification = $typeTarification;
        return $this;
    }

    public function getTarif(): ?int
    {
        return $this->tarif;
    }

    public function setTarif(?int $tarif): static
    {
        $this->tarif = $tarif;
        return $this;
    }

    public function getDureeEstimee(): ?int
    {
        return $this->dureeEstimee;
    }

    public function setDureeEstimee(
        ?int $dureeEstimee
    ): static {
        $this->dureeEstimee = $dureeEstimee;
        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;
        return $this;
    }
}