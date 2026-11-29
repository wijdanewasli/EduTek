<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\RapportStage;
use App\Entity\Soutenance;
use App\Entity\Stage;
use App\Entity\Utilisateur;
use App\Enum\StatutRapport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/stages', format: 'json')]
class StageController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    // ── GET /api/stages ────────────────────────────────────────────────────────

    #[Route('', name: 'stage_list', methods: ['GET'])]
    public function list(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        $repo = $this->em->getRepository(Stage::class);

        $stages = match (true) {
            $user instanceof Administrateur => $repo->findBy([], ['dateDebut' => 'DESC']),
            $user instanceof Etudiant       => $repo->findBy(['etudiant' => $user], ['dateDebut' => 'DESC']),
            $user instanceof Enseignant     => $repo->findBy(['enseignantEncadrant' => $user], ['dateDebut' => 'DESC']),
            default                         => [],
        };

        return $this->json(['stages' => array_map([$this, 'serializeStage'], $stages)]);
    }

    // ── POST /api/stages ───────────────────────────────────────────────────────

    #[Route('', name: 'stage_create', methods: ['POST'])]
    public function create(#[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Etudiant) {
            return $this->json(['error' => 'Seuls les étudiants peuvent déclarer un stage.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);

        foreach (['entreprise', 'sujet', 'dateDebut', 'dateFin'] as $required) {
            if (empty($data[$required])) {
                return $this->json(['error' => "Champ requis: {$required}"], Response::HTTP_BAD_REQUEST);
            }
        }

        $stage = new Stage();
        $stage->setEtudiant($user);
        $stage->setEntreprise($data['entreprise']);
        $stage->setSujet($data['sujet']);
        $stage->setEmail($data['email'] ?? null);

        try {
            $stage->setDateDebut(new \DateTime($data['dateDebut']));
            $stage->setDateFin(new \DateTime($data['dateFin']));
        } catch (\Exception) {
            return $this->json(['error' => 'Format de date invalide. Utiliser: Y-m-d'], Response::HTTP_BAD_REQUEST);
        }

        // Optionally assign encadrant
        if (!empty($data['enseignantEncadrantId'])) {
            $encadrant = $this->em->getRepository(Enseignant::class)->find($data['enseignantEncadrantId']);
            if ($encadrant) $stage->setEnseignantEncadrant($encadrant);
        }

        $this->em->persist($stage);
        $this->em->flush();

        return $this->json(
            ['message' => 'Stage déclaré.', 'stage' => $this->serializeStage($stage)],
            Response::HTTP_CREATED
        );
    }

    // ── POST /api/stages/{id}/rapport ──────────────────────────────────────────

    #[Route('/{id}/rapport', name: 'stage_rapport', methods: ['POST'])]
    public function rapport(string $id, #[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        $stage = $this->em->getRepository(Stage::class)->find($id);
        if (!$stage) {
            return $this->json(['error' => 'Stage introuvable.'], Response::HTTP_NOT_FOUND);
        }

        if (!$user instanceof Etudiant || $stage->getEtudiant() !== $user) {
            return $this->json(['error' => 'Accès non autorisé.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);

        if (empty($data['fichier'])) {
            return $this->json(['error' => 'Le chemin du fichier est requis.'], Response::HTTP_BAD_REQUEST);
        }

        if ($stage->getRapport()) {
            // Update existing
            $rapport = $stage->getRapport();
            $rapport->setFichier($data['fichier']);
            $rapport->setStatut(StatutRapport::DEPOSE);
            $rapport->setDateDepot(new \DateTime());
        } else {
            $rapport = new RapportStage();
            $rapport->setStage($stage);
            $rapport->setFichier($data['fichier']);
            $this->em->persist($rapport);
        }

        $this->em->flush();

        return $this->json(['message' => 'Rapport soumis.', 'rapport' => $this->serializeRapport($rapport)]);
    }

    // ── POST /api/stages/{id}/soutenance ───────────────────────────────────────

    #[Route('/{id}/soutenance', name: 'stage_soutenance', methods: ['POST'])]
    public function soutenance(string $id, #[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Administrateur && !$user instanceof Enseignant) {
            return $this->json(['error' => 'Réservé aux enseignants et administrateurs.'], Response::HTTP_FORBIDDEN);
        }

        $stage = $this->em->getRepository(Stage::class)->find($id);
        if (!$stage) {
            return $this->json(['error' => 'Stage introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);

        if (empty($data['date'])) {
            return $this->json(['error' => 'La date de soutenance est requise.'], Response::HTTP_BAD_REQUEST);
        }

        $soutenance = $stage->getSoutenance() ?? new Soutenance();
        $soutenance->setStage($stage);

        try {
            $soutenance->setDate(new \DateTime($data['date']));
        } catch (\Exception) {
            return $this->json(['error' => 'Format de date invalide.'], Response::HTTP_BAD_REQUEST);
        }

        if (isset($data['salle']))     $soutenance->setSalle($data['salle']);
        if (isset($data['noteSur20'])) $soutenance->setNoteSur20((string)$data['noteSur20']);
        if (isset($data['jury']))      $soutenance->setJury($data['jury']);

        if (!$stage->getSoutenance()) {
            $this->em->persist($soutenance);
        }

        $this->em->flush();

        return $this->json(['message' => 'Soutenance planifiée.', 'soutenance' => $this->serializeSoutenance($soutenance)]);
    }

    // ── Serializers ────────────────────────────────────────────────────────────

    private function serializeStage(Stage $s): array
    {
        return [
            'id'                  => $s->getId(),
            'entreprise'          => $s->getEntreprise(),
            'email'               => $s->getEmail(),
            'sujet'               => $s->getSujet(),
            'dateDebut'           => $s->getDateDebut()->format('Y-m-d'),
            'dateFin'             => $s->getDateFin()->format('Y-m-d'),
            'etudiant'            => [
                'id'     => $s->getEtudiant()->getId(),
                'nom'    => $s->getEtudiant()->getNom(),
                'prenom' => $s->getEtudiant()->getPrenom(),
            ],
            'enseignantEncadrant' => $s->getEnseignantEncadrant() ? [
                'id'     => $s->getEnseignantEncadrant()->getId(),
                'nom'    => $s->getEnseignantEncadrant()->getNom(),
                'prenom' => $s->getEnseignantEncadrant()->getPrenom(),
            ] : null,
            'rapport'             => $s->getRapport() ? $this->serializeRapport($s->getRapport()) : null,
            'soutenance'          => $s->getSoutenance() ? $this->serializeSoutenance($s->getSoutenance()) : null,
        ];
    }

    private function serializeRapport(RapportStage $r): array
    {
        return [
            'id'        => $r->getId(),
            'fichier'   => $r->getFichier(),
            'statut'    => $r->getStatut()->value,
            'dateDepot' => $r->getDateDepot()->format('Y-m-d H:i:s'),
            'feedback'  => $r->getFeedback(),
        ];
    }

    private function serializeSoutenance(Soutenance $s): array
    {
        return [
            'id'        => $s->getId(),
            'date'      => $s->getDate()->format('Y-m-d H:i'),
            'salle'     => $s->getSalle(),
            'noteSur20' => $s->getNoteSur20(),
            'jury'      => $s->getJury(),
        ];
    }
}
