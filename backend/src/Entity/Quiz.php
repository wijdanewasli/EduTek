<?php

namespace App\Entity;

use App\Enum\StatutQuiz;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use App\Entity\Classe;

#[ORM\Entity]
#[ORM\Table(name: 'quiz')]
class Quiz
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Cours::class, inversedBy: 'quizzes')]
    #[ORM\JoinColumn(name: 'cours_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Cours $cours;

    /** @var Collection<int, Classe> */
    #[ORM\ManyToMany(targetEntity: Classe::class)]
    #[ORM\JoinTable(name: 'quiz_classe')]
    #[ORM\JoinColumn(name: 'quiz_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'classe_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $classesCibles;

    #[ORM\Column(type: 'string', length: 200)]
    private string $titre;

    #[ORM\Column(name: 'duree_minutes', type: 'integer', options: ['default' => 30])]
    private int $dureeMinutes = 30;

    #[ORM\Column(name: 'date_limite', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dateLimite = null;

    #[ORM\Column(type: 'string', enumType: StatutQuiz::class, options: ['default' => 'PUBLIE'])]
    private StatutQuiz $statut = StatutQuiz::PUBLIE;

    #[ORM\OneToMany(mappedBy: 'quiz', targetEntity: QuestionQuiz::class, cascade: ['remove'])]
    private Collection $questions;

    #[ORM\OneToMany(mappedBy: 'quiz', targetEntity: TentativeQuiz::class, cascade: ['remove'])]
    private Collection $tentatives;

    public function __construct()
    {
        $this->id         = \Symfony\Component\Uid\Uuid::v4()->toRfc4122();
        $this->questions  = new ArrayCollection();
        $this->tentatives = new ArrayCollection();
        $this->classesCibles = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): static { $this->id = $id; return $this; }

    public function getCours(): Cours { return $this->cours; }
    public function setCours(Cours $cours): static { $this->cours = $cours; return $this; }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(string $titre): static { $this->titre = $titre; return $this; }

    public function getDureeMinutes(): int { return $this->dureeMinutes; }
    public function setDureeMinutes(int $dureeMinutes): static { $this->dureeMinutes = $dureeMinutes; return $this; }

    public function getDateLimite(): ?\DateTimeInterface { return $this->dateLimite; }
    public function setDateLimite(?\DateTimeInterface $dateLimite): static { $this->dateLimite = $dateLimite; return $this; }

    public function getStatut(): StatutQuiz { return $this->statut; }
    public function setStatut(StatutQuiz $statut): static { $this->statut = $statut; return $this; }

    public function getQuestions(): Collection { return $this->questions; }
    public function getTentatives(): Collection { return $this->tentatives; }
    /** @return Collection<int, Classe> */
    public function getClassesCibles(): Collection { return $this->classesCibles; }

    public function ajouterClasseCible(Classe $classe): static
    {
        if (!$this->classesCibles->contains($classe)) {
            $this->classesCibles->add($classe);
        }

        return $this;
    }

    public function retirerClasseCible(Classe $classe): static
    {
        $this->classesCibles->removeElement($classe);

        return $this;
    }
}
