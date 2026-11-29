<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'api_token')]
class ApiToken
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'utilisateur_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Utilisateur $utilisateur;

    #[ORM\Column(type: 'string', length: 64, unique: true)]
    private string $token;

    #[ORM\Column(name: 'expires_at', type: 'datetime')]
    private \DateTimeInterface $expiresAt;

    #[ORM\Column(name: 'created_at', type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeInterface $createdAt;

    public function __construct(Utilisateur $utilisateur, int $lifetimeHours = 24)
    {
        $this->id          = \Symfony\Component\Uid\Uuid::v4()->toRfc4122();
        $this->utilisateur = $utilisateur;
        $this->token       = bin2hex(random_bytes(32));
        $this->createdAt   = new \DateTime();
        $this->expiresAt   = (new \DateTime())->modify("+{$lifetimeHours} hours");
    }

    public function isValid(): bool
    {
        return $this->expiresAt > new \DateTime();
    }

    public function getId(): string               { return $this->id; }
    public function getUtilisateur(): Utilisateur { return $this->utilisateur; }
    public function getToken(): string            { return $this->token; }
    public function getExpiresAt(): \DateTimeInterface { return $this->expiresAt; }
    public function getCreatedAt(): \DateTimeInterface { return $this->createdAt; }
}
