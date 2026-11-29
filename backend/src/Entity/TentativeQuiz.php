<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tentative_quiz')]
class TentativeQuiz
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Quiz::class, inversedBy: 'tentatives')]
    #[ORM\JoinColumn(name: 'quiz_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Quiz $quiz;

    #[ORM\ManyToOne(targetEntity: Etudiant::class, inversedBy: 'tentativesQuiz')]
    #[ORM\JoinColumn(name: 'etudiant_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $reponses = null;

    #[ORM\Column(name: 'date_debut', type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeInterface $dateDebut;

    #[ORM\Column(name: 'date_fin', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dateFin = null;

    #[ORM\Column(name: 'note_sur20', type: 'decimal', precision: 5, scale: 2, nullable: true)]
    private ?string $noteSur20 = null;

    public function __construct()
    {
        $this->id        = \Symfony\Component\Uid\Uuid::v4()->toRfc4122();
        $this->dateDebut = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): static { $this->id = $id; return $this; }

    public function getQuiz(): Quiz { return $this->quiz; }
    public function setQuiz(Quiz $quiz): static { $this->quiz = $quiz; return $this; }

    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function setEtudiant(Etudiant $etudiant): static { $this->etudiant = $etudiant; return $this; }

    public function getReponses(): ?array { return $this->reponses; }
    public function setReponses(?array $reponses): static { $this->reponses = $reponses; return $this; }

    public function getDateDebut(): \DateTimeInterface { return $this->dateDebut; }
    public function setDateDebut(\DateTimeInterface $dateDebut): static { $this->dateDebut = $dateDebut; return $this; }

    public function getDateFin(): ?\DateTimeInterface { return $this->dateFin; }
    public function setDateFin(?\DateTimeInterface $dateFin): static { $this->dateFin = $dateFin; return $this; }

    public function getNoteSur20(): ?string { return $this->noteSur20; }
    public function setNoteSur20(?string $noteSur20): static { $this->noteSur20 = $noteSur20; return $this; }
}
