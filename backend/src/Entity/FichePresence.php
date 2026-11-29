<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

#[ORM\Entity]
#[ORM\Table(name: 'fiche_presence')]
#[ORM\UniqueConstraint(name: 'uq_fiche_date', columns: ['seance_id', 'date'])]
class FichePresence
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Seance::class, inversedBy: 'fichesPresence')]
    #[ORM\JoinColumn(name: 'seance_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Seance $seance;

    #[ORM\Column(type: 'date')]
    private \DateTimeInterface $date;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $cloturee = false;

    #[ORM\OneToMany(mappedBy: 'fichePresence', targetEntity: LignePresence::class, cascade: ['remove'])]
    private Collection $lignes;

    public function __construct()
    {
        $this->id     = \Symfony\Component\Uid\Uuid::v4()->toRfc4122();
        $this->lignes = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): static { $this->id = $id; return $this; }

    public function getSeance(): Seance { return $this->seance; }
    public function setSeance(Seance $seance): static { $this->seance = $seance; return $this; }

    public function getDate(): \DateTimeInterface { return $this->date; }
    public function setDate(\DateTimeInterface $date): static { $this->date = $date; return $this; }

    public function isCloturee(): bool { return $this->cloturee; }
    public function setCloturee(bool $cloturee): static { $this->cloturee = $cloturee; return $this; }

    public function getLignes(): Collection { return $this->lignes; }
    public function addLigne(LignePresence $ligne): static
    {
        if (!$this->lignes->contains($ligne)) {
            $this->lignes->add($ligne);
            $ligne->setFichePresence($this);
        }
        return $this;
    }
    public function removeLigne(LignePresence $ligne): static
    {
        $this->lignes->removeElement($ligne);
        return $this;
    }
}
