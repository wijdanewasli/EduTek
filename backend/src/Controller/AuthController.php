<?php

namespace App\Controller;

use App\Entity\ApiToken;
use App\Entity\Administrateur;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api', format: 'json')]
class AuthController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface      $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {}

    // ── POST /api/login ────────────────────────────────────────────────────────

    #[Route('/login', name: 'api_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!isset($data['email'], $data['password'])) {
            return $this->json(['error' => 'email et password requis.'], Response::HTTP_BAD_REQUEST);
        }

        /** @var Utilisateur|null $user */
        $user = $this->em->getRepository(Utilisateur::class)
            ->findOneBy(['email' => $data['email']]);

        if (!$user || !$this->hasher->isPasswordValid($user, $data['password'])) {
            return $this->json(['error' => 'Identifiants incorrects.'], Response::HTTP_UNAUTHORIZED);
        }

        if (!$user->isActif()) {
            return $this->json(['error' => 'Compte désactivé.'], Response::HTTP_FORBIDDEN);
        }

        // Create token (24h)
        $apiToken = new ApiToken($user, 24);
        $this->em->persist($apiToken);
        $this->em->flush();

        return $this->json([
            'token' => $apiToken->getToken(),
            'user'  => $this->serializeUser($user),
        ]);
    }

    // ── GET /api/me ────────────────────────────────────────────────────────────

    #[Route('/me', name: 'api_me', methods: ['GET'])]
    public function me(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        return $this->json(['user' => $this->serializeUser($user)]);
    }

    // ── POST /api/logout ───────────────────────────────────────────────────────

    #[Route('/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        $header   = $request->headers->get('Authorization', '');
        $tokenStr = substr($header, 7);

        if ($tokenStr) {
            $apiToken = $this->em->getRepository(ApiToken::class)
                ->findOneBy(['token' => $tokenStr]);
            if ($apiToken) {
                $this->em->remove($apiToken);
                $this->em->flush();
            }
        }

        return $this->json(['message' => 'Déconnexion réussie.']);
    }

    #[Route('/password', name: 'api_password_change', methods: ['PATCH'])]
    public function changePassword(#[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (
            !is_array($data)
            || !is_string($data['currentPassword'] ?? null)
            || !is_string($data['newPassword'] ?? null)
        ) {
            return $this->json(['error' => 'Mot de passe actuel et nouveau mot de passe requis.'], Response::HTTP_BAD_REQUEST);
        }
        if (!$this->hasher->isPasswordValid($user, $data['currentPassword'])) {
            return $this->json(['error' => 'Le mot de passe actuel est incorrect.'], Response::HTTP_UNAUTHORIZED);
        }
        if (strlen($data['newPassword']) < 8) {
            return $this->json(['error' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.'], Response::HTTP_BAD_REQUEST);
        }

        if ($data['newPassword'] === $data['currentPassword']) {
            return $this->json(['error' => 'Le nouveau mot de passe doit être différent de l\'actuel.'], Response::HTTP_BAD_REQUEST);
        }

        $user->setPassword($this->hasher->hashPassword($user, $data['newPassword']));
        $user->setDoitChangerMotDePasse(false);
        $this->em->flush();

        return $this->json(['message' => 'Mot de passe modifié.']);
    }

    // ── Helper ─────────────────────────────────────────────────────────────────

    private function serializeUser(Utilisateur $user): array
    {
        $data = [
            'id'     => $user->getId(),
            'nom'    => $user->getNom(),
            'prenom' => $user->getPrenom(),
            'email'  => $user->getEmail(),
            'role'   => $user->getRoles()[0],
            'actif'  => $user->isActif(),
            'doitChangerMotDePasse' => $user->doitChangerMotDePasse(),
        ];

        if ($user instanceof Etudiant) {
            $data['numeroInscription'] = $user->getNumeroInscription();
            $data['classe'] = $user->getClasse()?->getNom();
        }

        if ($user instanceof Enseignant) {
            $data['matricule']  = $user->getMatricule();
            $data['specialite'] = $user->getSpecialite();
            $data['grade']      = $user->getGrade();
        }

        if ($user instanceof Administrateur) {
            $data['niveauAcces'] = $user->getNiveauAcces();
        }

        return $data;
    }
}
