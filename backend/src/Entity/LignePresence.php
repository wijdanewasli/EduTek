<?php

namespace App\Entity;

use App\Enum\StatutPresence;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ligne_presence')]
#[ORM\UniqueConstraint(name: 'uq_ligne_etudiant', columns: ['fiche_presence_id', 'etudiant_id'])]
class LignePresence
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: FichePresence::class, inversedBy: 'lignes')]
    #[ORM\JoinColumn(name: 'fiche_presence_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private FichePresence $fichePresence;

    #[ORM\ManyToOne(targetEntity: Etudiant::class, inversedBy: 'lignesPresence')]
    #[ORM\JoinColumn(name: 'etudiant_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Etudiant $etudiant;

    #[ORM\Column(type: 'string', enumType: StatutPresence::class, options: ['default' => 'PRESENT'])]
    private StatutPresence $statut = StatutPresence::PRESENT;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $motif = null;

    public function __construct()
    {
        $this->id = \Symfony\Component\Uid\Uuid::v4()->toRfc4122();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): static { $this->id = $id; return $this; }

    public function getFichePresence(): FichePresence { return $this->fichePresence; }
    public function setFichePresence(FichePresence $fichePresence): static { $this->fichePresence = $fichePresence; return $this; }

    public function getEtudiant(): Etudiant { return $this->etudiant; }
    public function setEtudiant(Etudiant $etudiant): static { $this->etudiant = $etudiant; return $this; }

    public function getStatut(): StatutPresence { return $this->statut; }
    public function setStatut(StatutPresence $statut): static { $this->statut = $statut; return $this; }

    public function getMotif(): ?string { return $this->motif; }
    public function setMotif(?string $motif): static { $this->motif = $motif; return $this; }
}
