<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
#[ORM\Entity]
#[ORM\Table(name: 'etudiant')]
class Etudiant extends Utilisateur
{
    #[ORM\Column(length: 30, unique: true)]
    private string $numeroInscription = '';

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dateNaissance = null;

    #[ORM\ManyToOne(targetEntity: Classe::class, inversedBy: 'etudiants')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Classe $classe = null;

    /**
     * @var Collection<int, DemandeDocument>
     */
    #[ORM\OneToMany(
        mappedBy: 'etudiant',
        targetEntity: DemandeDocument::class
    )]
    private Collection $demandesDocuments;

    /**
     * @var Collection<int, DemandeCertification>
     */
    #[ORM\OneToMany(
        mappedBy: 'etudiant',
        targetEntity: DemandeCertification::class
    )]
    private Collection $demandesCertifications;

    /**
     * @var Collection<int, Stage>
     */
    #[ORM\OneToMany(mappedBy: 'etudiant', targetEntity: Stage::class)]
    private Collection $stages;

    public function getRoles(): array { return ['ROLE_ETUDIANT', 'ROLE_USER']; }

    /**
     * @return Collection<int, DemandeDocument>
     */
    public function getDemandesDocuments(): Collection
    {
        return $this->demandesDocuments;
    }

    public function addDemandeDocument(DemandeDocument $demandeDocument): static
    {
        if (!$this->demandesDocuments->contains($demandeDocument)) {
            $this->demandesDocuments->add($demandeDocument);

            if ($demandeDocument->getEtudiant() !== $this) {
                $demandeDocument->setEtudiant($this);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, DemandeCertification>
     */
    public function getDemandesCertifications(): Collection
    {
        return $this->demandesCertifications;
    }

    public function addDemandeCertification(DemandeCertification $demandeCertification): static
    {
        if (!$this->demandesCertifications->contains($demandeCertification)) {
            $this->demandesCertifications->add($demandeCertification);

            if ($demandeCertification->getEtudiant() !== $this) {
                $demandeCertification->setEtudiant($this);
            }
        }

        return $this;
    }

    public function getNumeroInscription(): string { return $this->numeroInscription; }
    public function setNumeroInscription(string $n): static { $this->numeroInscription = $n; return $this; }
    public function getDateNaissance(): ?\DateTimeImmutable { return $this->dateNaissance; }
    public function setDateNaissance(?\DateTimeImmutable $d): static { $this->dateNaissance = $d; return $this; }
    public function getClasse(): ?Classe { return $this->classe; }
    public function setClasse(?Classe $classe): static { $this->classe = $classe; return $this; }
}
