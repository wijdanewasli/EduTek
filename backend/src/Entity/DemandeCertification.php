<?php

namespace App\Entity;

use App\Enum\StatutDemande;
use App\Repository\DemandeCertificationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DemandeCertificationRepository::class)]
#[ORM\Table(name: 'demande_certification')]
class DemandeCertification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    private string $nomCertification = '';

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    private string $motivation = '';

    #[ORM\Column(enumType: StatutDemande::class)]
    private StatutDemande $statut = StatutDemande::EN_ATTENTE;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $processus = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dateExamen = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $salle = null;

    #[ORM\Column]
    private \DateTimeImmutable $dateDemande;

    #[ORM\ManyToOne(inversedBy: 'demandesCertifications')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Etudiant $etudiant = null;

    public function getEtudiant(): ?Etudiant
    {
        return $this->etudiant;
    }

    public function setEtudiant(Etudiant $etudiant): static
    {
        if ($this->etudiant === $etudiant) {
            return $this;
        }

        $this->etudiant = $etudiant;
        $etudiant->addDemandeCertification($this);

        return $this;
    }
    public function __construct()
    {
        $this->dateDemande = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNomCertification(): string
    {
        return $this->nomCertification;
    }

    public function setNomCertification(string $nomCertification): static
    {
        $this->nomCertification = $nomCertification;
        return $this;
    }

    public function getMotivation(): string
    {
        return $this->motivation;
    }

    public function setMotivation(string $motivation): static
    {
        $this->motivation = $motivation;
        return $this;
    }

    public function getStatut(): StatutDemande
    {
        return $this->statut;
    }

    public function getProcessus(): ?string
    {
        return $this->processus;
    }

    public function setProcessus(?string $processus): static
    {
        $this->processus = $processus;
        return $this;
    }

    public function getDateExamen(): ?\DateTimeImmutable
    {
        return $this->dateExamen;
    }

    public function setDateExamen(?\DateTimeImmutable $dateExamen): static
    {
        $this->dateExamen = $dateExamen;
        return $this;
    }

    public function getSalle(): ?string
    {
        return $this->salle;
    }

    public function setSalle(?string $salle): static
    {
        $this->salle = $salle;
        return $this;
    }

    public function getDateDemande(): \DateTimeImmutable
    {
        return $this->dateDemande;
    }

    public function valider(): void
    {
        $this->statut = StatutDemande::VALIDEE;
    }

    public function refuser(): void
    {
        $this->statut = StatutDemande::REFUSEE;
    }

    public function mettreEnCours(): void
    {
        $this->statut = StatutDemande::EN_COURS;
    }
}
