<?php

namespace App\Entity;

use App\Enum\StatutRapport;
use App\Repository\RapportStageRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: RapportStageRepository::class)]
#[ORM\Table(name: 'rapport_stage')]
class RapportStage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $fichier = '';

    #[ORM\Column]
    private \DateTimeImmutable $dateDepot;

    #[ORM\Column(enumType: StatutRapport::class)]
    private StatutRapport $statut = StatutRapport::NON_DEPOSE;

    #[ORM\Column(type: 'text')]
    private string $feedback = '';

    // Inverse side of the OneToOne relationship.
    #[ORM\OneToOne(mappedBy: 'rapportStage', targetEntity: Stage::class)]
    private ?Stage $stage = null;

    public function __construct()
    {
        $this->dateDepot = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function setFichier(string $fichier): static
    {
        $this->fichier = $fichier;
        return $this;
    }

    public function getDateDepot(): \DateTimeImmutable
    {
        return $this->dateDepot;
    }

    public function getStatut(): StatutRapport
    {
        return $this->statut;
    }

    public function getFeedback(): string
    {
        return $this->feedback;
    }

    public function setFeedback(string $feedback): static
    {
        $this->feedback = $feedback;
        return $this;
    }

    public function getStage(): ?Stage
    {
        return $this->stage;
    }

    public function setStage(Stage $stage): static
    {
        if ($this->stage === $stage) {
            return $this;
        }

        $this->stage = $stage;

        if ($stage->getRapportStage() !== $this) {
            $stage->setRapportStage($this);
        }

        return $this;
    }

    public function soumettreRapport(): void
    {
        $this->statut = StatutRapport::DEPOSE;
        $this->dateDepot = new \DateTimeImmutable();
    }

    public function valider(): void
    {
        $this->statut = StatutRapport::VALIDE;
    }

    public function demanderCorrection(): void
    {
        $this->statut = StatutRapport::A_CORRIGER;
    }
}
