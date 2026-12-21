<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'note')]
class Note
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Etudiant::class, inversedBy: 'notes')]
    #[ORM\JoinColumn(name: 'etudiant_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\ManyToOne(targetEntity: Matiere::class, inversedBy: 'notes')]
    #[ORM\JoinColumn(name: 'matiere_id', referencedColumnName: 'id', onDelete: 'RESTRICT')]
    private Matiere $matiere;

    #[ORM\ManyToOne(targetEntity: AnneeAcademique::class, inversedBy: 'notes')]
    #[ORM\JoinColumn(name: 'annee_id', referencedColumnName: 'id', onDelete: 'RESTRICT')]
    private AnneeAcademique $annee;

    #[ORM\ManyToOne(targetEntity: SoumissionDevoir::class)]
    #[ORM\JoinColumn(name: 'soumission_devoir_id', referencedColumnName: 'id', nullable: true, unique: true, onDelete: 'SET NULL')]
    private ?SoumissionDevoir $soumissionDevoir = null;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2)]
    private string $score;

    #[ORM\Column(type: 'decimal', precision: 4, scale: 2, options: ['default' => '1.00'])]
    private string $coefficient = '1.00';

    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $semestre = 1;

    #[ORM\Column(name: 'date_saisie', type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeInterface $dateSaisie;

    public function __construct()
    {
        $this->id         = \Symfony\Component\Uid\Uuid::v4()->toRfc4122();
        $this->dateSaisie = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): static { $this->id = $id; return $this; }

    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function setEtudiant(Etudiant $etudiant): static { $this->etudiant = $etudiant; return $this; }

    public function getMatiere(): Matiere { return $this->matiere; }
    public function setMatiere(Matiere $matiere): static { $this->matiere = $matiere; return $this; }

    public function getAnnee(): AnneeAcademique { return $this->annee; }
    public function setAnnee(AnneeAcademique $annee): static { $this->annee = $annee; return $this; }
    public function getSoumissionDevoir(): ?SoumissionDevoir { return $this->soumissionDevoir; }
    public function setSoumissionDevoir(?SoumissionDevoir $soumissionDevoir): static { $this->soumissionDevoir = $soumissionDevoir; return $this; }

    public function getScore(): string { return $this->score; }
    public function setScore(string $score): static { $this->score = $score; return $this; }

    public function getCoefficient(): string { return $this->coefficient; }
    public function setCoefficient(string $coefficient): static { $this->coefficient = $coefficient; return $this; }

    public function getSemestre(): int { return $this->semestre; }
    public function setSemestre(int $semestre): static { $this->semestre = $semestre; return $this; }

    public function getDateSaisie(): \DateTimeInterface { return $this->dateSaisie; }
    public function setDateSaisie(\DateTimeInterface $dateSaisie): static { $this->dateSaisie = $dateSaisie; return $this; }
}
