<?php

namespace App\Security;

use App\Entity\ApiToken;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Reads "Authorization: Bearer <token>", finds the ApiToken created by /api/login
 * and returns its user. Expired tokens and disabled accounts are rejected (401).
 */
final class ApiTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        /** @var ApiToken|null $token */
        $token = $this->em->getRepository(ApiToken::class)->findOneBy(['token' => $accessToken]);

        if (!$token) {
            throw new BadCredentialsException('Token invalide.');
        }

        if (!$token->isValid()) {
            throw new CustomUserMessageAuthenticationException('Token expiré, reconnectez-vous.');
        }

        $user = $token->getUtilisateur();

        if (!$user->isActif()) {
            throw new CustomUserMessageAuthenticationException('Compte désactivé.');
        }

        // Give the already-loaded user back to Symfony instead of reloading it by email.
        return new UserBadge($user->getUserIdentifier(), fn () => $user);
    }
}
