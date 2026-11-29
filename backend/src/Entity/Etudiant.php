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
    /** @var Collection<int, LignePresence> */
#[ORM\OneToMany(mappedBy: 'etudiant', targetEntity: LignePresence::class)]
private Collection $lignesPresence;

/** @var Collection<int, Note> */
#[ORM\OneToMany(mappedBy: 'etudiant', targetEntity: Note::class)]
private Collection $notes;

/** @var Collection<int, TentativeQuiz> */
#[ORM\OneToMany(mappedBy: 'etudiant', targetEntity: TentativeQuiz::class)]
private Collection $tentativesQuiz;
    public function __construct()
{
    parent::__construct();

    $this->demandesDocuments = new ArrayCollection();
    $this->demandesCertifications = new ArrayCollection();
    $this->stages = new ArrayCollection();
    $this->lignesPresence = new ArrayCollection();
    $this->notes = new ArrayCollection();
    $this->tentativesQuiz = new ArrayCollection();
}
    public function addStage(Stage $stage): static
{
    if (!$this->stages->contains($stage)) {
        $this->stages->add($stage);

        if ($stage->getEtudiant() !== $this) {
            $stage->setEtudiant($this);
        }
    }

    return $this;
}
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
