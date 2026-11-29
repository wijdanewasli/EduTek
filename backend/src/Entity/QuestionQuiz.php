<?php

namespace App\Entity;

use App\Enum\TypeQuestion;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'question_quiz')]
class QuestionQuiz
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Quiz::class, inversedBy: 'questions')]
    #[ORM\JoinColumn(name: 'quiz_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Quiz $quiz;

    #[ORM\Column(type: 'text')]
    private string $enonce;

    #[ORM\Column(type: 'string', enumType: TypeQuestion::class)]
    private TypeQuestion $type;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $options = null;

    #[ORM\Column(name: 'reponse_correcte', type: 'text')]
    private string $reponseCorrecte;

    #[ORM\Column(type: 'decimal', precision: 4, scale: 2, options: ['default' => '1.00'])]
    private string $points = '1.00';

    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $ordre = 1;

    public function __construct()
    {
        $this->id = \Symfony\Component\Uid\Uuid::v4()->toRfc4122();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): static { $this->id = $id; return $this; }

    public function getQuiz(): Quiz { return $this->quiz; }
    public function setQuiz(Quiz $quiz): static { $this->quiz = $quiz; return $this; }

    public function getEnonce(): string { return $this->enonce; }
    public function setEnonce(string $enonce): static { $this->enonce = $enonce; return $this; }

    public function getType(): TypeQuestion { return $this->type; }
    public function setType(TypeQuestion $type): static { $this->type = $type; return $this; }

    public function getOptions(): ?array { return $this->options; }
    public function setOptions(?array $options): static { $this->options = $options; return $this; }

    public function getReponseCorrecte(): string { return $this->reponseCorrecte; }
    public function setReponseCorrecte(string $reponseCorrecte): static { $this->reponseCorrecte = $reponseCorrecte; return $this; }

    public function getPoints(): string { return $this->points; }
    public function setPoints(string $points): static { $this->points = $points; return $this; }

    public function getOrdre(): int { return $this->ordre; }
    public function setOrdre(int $ordre): static { $this->ordre = $ordre; return $this; }
}
