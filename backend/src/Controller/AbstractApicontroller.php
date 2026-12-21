<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\Cours;
use App\Entity\Enseignant;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Small helpers shared by the EduTek write endpoints.
 */
abstract class AbstractApiController extends AbstractController
{
    public function __construct(protected readonly EntityManagerInterface $em) {}

    /** Decodes the JSON body. Returns null when the body is not a JSON object. */
    protected function body(Request $request): ?array
    {
        $raw = $request->getContent();
        if ($raw === '') {
            return [];
        }
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        return is_array($data) ? $data : null;
    }

    protected function error(string $message, int $status = Response::HTTP_BAD_REQUEST, array $extra = []): JsonResponse
    {
        return $this->json(['error' => $message] + $extra, $status);
    }

    protected function invalidJson(): JsonResponse
    {
        return $this->error('Corps de requête JSON invalide.');
    }

    protected function forbidden(string $message = 'Accès non autorisé.'): JsonResponse
    {
        return $this->error($message, Response::HTTP_FORBIDDEN);
    }

    protected function notFound(string $message = 'Ressource introuvable.'): JsonResponse
    {
        return $this->error($message, Response::HTTP_NOT_FOUND);
    }

    protected function validation(array $errors): JsonResponse
    {
        return $this->json(['error' => 'Données invalides.', 'details' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** True for an admin, or for the teacher who owns this course. */
    protected function peutGererCours(Utilisateur $user, Cours $cours): bool
    {
        return $user instanceof Administrateur
            || ($user instanceof Enseignant && $cours->getEnseignant()?->getId() === $user->getId());
    }

    /** Parses an ISO 8601 / "Y-m-d H:i" date. Returns null when invalid. */
    protected function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    /** Accepts 12, 12.5, "12.5" or "12,5". Returns null when not a number. */
    protected function parseNumber(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value)) {
            $v = str_replace(',', '.', trim($value));
            if (is_numeric($v)) {
                return (float) $v;
            }
        }
        return null;
    }

    protected function parseInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
            return (int) $value;
        }
        return null;
    }
}
