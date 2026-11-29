<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'message')]
class Message
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class, inversedBy: 'messagesEnvoyes')]
    #[ORM\JoinColumn(name: 'expediteur_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Utilisateur $expediteur;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class, inversedBy: 'messagesRecus')]
    #[ORM\JoinColumn(name: 'destinataire_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Utilisateur $destinataire;

    #[ORM\Column(type: 'text')]
    private string $contenu;

    #[ORM\Column(type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeInterface $horodatage;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $lu = false;

    public function __construct()
    {
        $this->id          = \Symfony\Component\Uid\Uuid::v4()->toRfc4122();
        $this->horodatage  = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): static { $this->id = $id; return $this; }

    public function getExpediteur(): Utilisateur { return $this->expediteur; }
    public function setExpediteur(Utilisateur $expediteur): static { $this->expediteur = $expediteur; return $this; }

    public function getDestinataire(): Utilisateur { return $this->destinataire; }
    public function setDestinataire(Utilisateur $destinataire): static { $this->destinataire = $destinataire; return $this; }

    public function getContenu(): string { return $this->contenu; }
    public function setContenu(string $contenu): static { $this->contenu = $contenu; return $this; }

    public function getHorodatage(): \DateTimeInterface { return $this->horodatage; }
    public function setHorodatage(\DateTimeInterface $horodatage): static { $this->horodatage = $horodatage; return $this; }

    public function isLu(): bool { return $this->lu; }
    public function setLu(bool $lu): static { $this->lu = $lu; return $this; }
}
