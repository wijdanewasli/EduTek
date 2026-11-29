<?php

declare(strict_types=1);

namespace App\Entity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use App\Repository\MatiereRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MatiereRepository::class)]
class Matiere
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    #[Assert\NotBlank]
    private ?string $code = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    private ?string $intitule = null;

    #[ORM\Column]
    #[Assert\Positive]
    private float $coefficient = 1.0;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $volumeHoraire = 0;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 2)]
    private int $semestre = 1;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Filiere $filiere = null;
    /** @var Collection<int, Note> */
    #[ORM\OneToMany(mappedBy: 'matiere', targetEntity: Note::class)]
    private Collection $notes;

    /** @var Collection<int, Seance> */
    #[ORM\OneToMany(mappedBy: 'matiere', targetEntity: Seance::class)]
    private Collection $seances;

    public function __construct()
    {
    $this->notes = new ArrayCollection();
    $this->seances = new ArrayCollection();
    }
    public function getId(): ?int { return $this->id; }

    public function getCode(): ?string { return $this->code; }
    public function setCode(string $code): static { $this->code = $code; return $this; }

    public function getIntitule(): ?string { return $this->intitule; }
    public function setIntitule(string $intitule): static { $this->intitule = $intitule; return $this; }

    public function getCoefficient(): float { return $this->coefficient; }
    public function setCoefficient(float $coefficient): static { $this->coefficient = $coefficient; return $this; }

    public function getVolumeHoraire(): int { return $this->volumeHoraire; }
    public function setVolumeHoraire(int $volumeHoraire): static { $this->volumeHoraire = $volumeHoraire; return $this; }

    public function getSemestre(): int { return $this->semestre; }
    public function setSemestre(int $semestre): static { $this->semestre = $semestre; return $this; }

    public function getFiliere(): ?Filiere { return $this->filiere; }
    public function setFiliere(?Filiere $filiere): static { $this->filiere = $filiere; return $this; }
}
