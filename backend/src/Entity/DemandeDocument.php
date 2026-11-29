<?php


namespace App\Entity;

use App\Enum\Langue;
use App\Enum\StatutDemande;
use App\Enum\TypeDocument;
use App\Repository\DemandeDocumentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DemandeDocumentRepository::class)]
#[ORM\Table(name: 'demande_document')]
class DemandeDocument
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(enumType: TypeDocument::class)]
    private ?TypeDocument $type = null;

    #[ORM\Column(enumType: Langue::class)]
    private ?Langue $langue = null;

    #[ORM\Column(enumType: StatutDemande::class)]
    private StatutDemande $statut = StatutDemande::EN_ATTENTE;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $motif = '';

    #[ORM\Column]
    #[Assert\Positive]
    private int $nombreCopies = 1;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reponseScolarite = null;

    #[ORM\Column]
    private \DateTimeImmutable $dateDemande;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateTraitement = null;

    #[ORM\ManyToOne(inversedBy: 'demandesDocuments')]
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
        $etudiant->addDemandeDocument($this);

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

    public function getType(): ?TypeDocument
    {
        return $this->type;
    }

    public function setType(TypeDocument $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getLangue(): ?Langue
    {
        return $this->langue;
    }

    public function setLangue(Langue $langue): static
    {
        $this->langue = $langue;
        return $this;
    }

    public function getStatut(): StatutDemande
    {
        return $this->statut;
    }

    public function getMotif(): string
    {
        return $this->motif;
    }

    public function setMotif(string $motif): static
    {
        $this->motif = $motif;
        return $this;
    }

    public function getNombreCopies(): int
    {
        return $this->nombreCopies;
    }

    public function setNombreCopies(int $nombreCopies): static
    {
        $this->nombreCopies = $nombreCopies;
        return $this;
    }

    public function getReponseScolarite(): ?string
    {
        return $this->reponseScolarite;
    }

    public function setReponseScolarite(?string $reponseScolarite): static
    {
        $this->reponseScolarite = $reponseScolarite;
        return $this;
    }

    public function getDateDemande(): \DateTimeImmutable
    {
        return $this->dateDemande;
    }

    public function getDateTraitement(): ?\DateTimeImmutable
    {
        return $this->dateTraitement;
    }

    public function soumettre(): void
    {
        if (!$this->verifierLangue()) {
            throw new \LogicException('La langue choisie n’est pas autorisée pour ce document.');
        }

        if ($this->nombreCopies < 1) {
            throw new \LogicException('Le nombre de copies doit être positif.');
        }

        $this->statut = StatutDemande::EN_ATTENTE;
    }

    public function mettreEnCours(): void
    {
        $this->statut = StatutDemande::EN_COURS;
    }

    public function valider(): void
    {
        $this->statut = StatutDemande::VALIDEE;
        $this->dateTraitement = new \DateTimeImmutable();
    }

    public function refuser(): void
    {
        $this->statut = StatutDemande::REFUSEE;
        $this->dateTraitement = new \DateTimeImmutable();
    }

    public function verifierLangue(): bool
    {
        if ($this->type === null || $this->langue === null) {
            return false;
        }

        return match ($this->type) {
            TypeDocument::ATTESTATION_INSCRIPTION,
            TypeDocument::ATTESTATION_PRESENCE =>
            in_array($this->langue, [Langue::FR, Langue::EN, Langue::AR], true),

            TypeDocument::ATTESTATION_PAIEMENT,
            TypeDocument::ATTESTATION_REUSSITE,
            TypeDocument::ATTESTATION_DIPLOME =>
            in_array($this->langue, [Langue::FR, Langue::EN], true),
        };
    }
}
