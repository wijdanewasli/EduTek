<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\FichePresence;
use App\Entity\LignePresence;
use App\Entity\Seance;
use App\Entity\Utilisateur;
use App\Enum\StatutPresence;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/presences', format: 'json')]
class PresenceController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    // ── GET /api/presences ─────────────────────────────────────────────────────

    #[Route('', name: 'presences_list', methods: ['GET'])]
    public function list(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        if ($user instanceof Etudiant) {
            // Student sees their own presence lines
            $lignes = $this->em->getRepository(LignePresence::class)
                ->findBy(['etudiant' => $user]);

            return $this->json([
                'presences' => array_map(function (LignePresence $l) {
                    $fiche = $l->getFichePresence();
                    return [
                        'id'      => $l->getId(),
                        'statut'  => $l->getStatut()->value,
                        'motif'   => $l->getMotif(),
                        'date'    => $fiche->getDate()->format('Y-m-d'),
                        'seance'  => [
                            'id'      => $fiche->getSeance()->getId(),
                            'jour'    => $fiche->getSeance()->getJour()->value,
                            'matiere' => $fiche->getSeance()->getMatiere()->getIntitule(),
                            'salle'   => $fiche->getSeance()->getSalle(),
                        ],
                    ];
                }, $lignes),
            ]);
        }

        if ($user instanceof Enseignant) {
            // Teacher sees fiches for their seances
            $fiches = $this->em->createQueryBuilder()
                ->select('f')
                ->from(FichePresence::class, 'f')
                ->join('f.seance', 's')
                ->where('s.enseignant = :enseignant')
                ->setParameter('enseignant', $user)
                ->orderBy('f.date', 'DESC')
                ->getQuery()
                ->getResult();

            return $this->json(['fiches' => array_map([$this, 'serializeFiche'], $fiches)]);
        }

        if ($user instanceof Administrateur) {
            $fiches = $this->em->getRepository(FichePresence::class)
                ->findBy([], ['date' => 'DESC']);

            return $this->json(['fiches' => array_map([$this, 'serializeFiche'], $fiches)]);
        }

        return $this->json(['error' => 'Accès non autorisé.'], Response::HTTP_FORBIDDEN);
    }

    // ── POST /api/presences ────────────────────────────────────────────────────

    #[Route('', name: 'presences_create', methods: ['POST'])]
    public function create(#[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Enseignant) {
            return $this->json(['error' => 'Seuls les enseignants peuvent enregistrer la présence.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);

        if (empty($data['seanceId']) || empty($data['date']) || empty($data['lignes'])) {
            return $this->json(['error' => 'seanceId, date et lignes sont requis.'], Response::HTTP_BAD_REQUEST);
        }

        $seance = $this->em->getRepository(Seance::class)->find($data['seanceId']);
        if (!$seance) {
            return $this->json(['error' => 'Séance introuvable.'], Response::HTTP_NOT_FOUND);
        }

        if ($seance->getEnseignant() !== $user) {
            return $this->json(['error' => 'Cette séance ne vous appartient pas.'], Response::HTTP_FORBIDDEN);
        }

        try {
            $date = new \DateTime($data['date']);
        } catch (\Exception) {
            return $this->json(['error' => 'Format de date invalide.'], Response::HTTP_BAD_REQUEST);
        }

        // Check if fiche already exists for this seance+date
        $fiche = $this->em->getRepository(FichePresence::class)
            ->findOneBy(['seance' => $seance, 'date' => $date]);

        if (!$fiche) {
            $fiche = new FichePresence();
            $fiche->setSeance($seance);
            $fiche->setDate($date);
            $this->em->persist($fiche);
        }

        // Process each ligne: ['etudiantId' => '...', 'statut' => 'PRESENT', 'motif' => null]
        $etudiants = $this->em->getRepository(Etudiant::class);
        $errors    = [];

        foreach ($data['lignes'] as $ligneData) {
            $etudiant = $etudiants->find($ligneData['etudiantId'] ?? '');
            if (!$etudiant) {
                $errors[] = "Étudiant introuvable: " . ($ligneData['etudiantId'] ?? '?');
                continue;
            }

            $statut = StatutPresence::tryFrom($ligneData['statut'] ?? 'PRESENT') ?? StatutPresence::PRESENT;

            // Find or create ligne
            $ligne = null;
            foreach ($fiche->getLignes() as $l) {
                if ($l->getEtudiant() === $etudiant) {
                    $ligne = $l;
                    break;
                }
            }

            if (!$ligne) {
                $ligne = new LignePresence();
                $ligne->setFichePresence($fiche);
                $ligne->setEtudiant($etudiant);
                $this->em->persist($ligne);
            }

            $ligne->setStatut($statut);
            $ligne->setMotif($ligneData['motif'] ?? null);
        }

        $this->em->flush();

        return $this->json([
            'message' => 'Présence enregistrée.',
            'fiche'   => $this->serializeFiche($fiche),
            'errors'  => $errors,
        ], Response::HTTP_CREATED);
    }

    // ── PATCH /api/presences/{id} (justification par l'étudiant) ──────────────

    #[Route('/{id}', name: 'presences_justify', methods: ['PATCH'])]
    public function justify(#[CurrentUser] Utilisateur $user, string $id, Request $request): JsonResponse
    {
        if (!$user instanceof Etudiant) {
            return $this->json(['error' => 'Seuls les étudiants peuvent justifier une absence.'], Response::HTTP_FORBIDDEN);
        }

        $ligne = $this->em->getRepository(LignePresence::class)->find($id);
        if (!$ligne || $ligne->getEtudiant() !== $user) {
            return $this->json(['error' => 'Présence introuvable.'], Response::HTTP_NOT_FOUND);
        }

        if (!in_array($ligne->getStatut(), [StatutPresence::ABSENT, StatutPresence::RETARD], true)) {
            return $this->json(['error' => 'Seule une absence ou un retard peut être justifié.'], Response::HTTP_BAD_REQUEST);
        }

        $data  = json_decode($request->getContent(), true) ?? [];
        $motif = trim((string) ($data['motif'] ?? ''));
        if ($motif === '') {
            return $this->json(['error' => 'Le motif est requis.'], Response::HTTP_BAD_REQUEST);
        }

        $ligne->setStatut(StatutPresence::JUSTIFIE);
        $ligne->setMotif($motif);
        $this->em->flush();

        return $this->json([
            'message'  => 'Justificatif enregistré.',
            'presence' => ['id' => $ligne->getId(), 'statut' => $ligne->getStatut()->value, 'motif' => $ligne->getMotif()],
        ]);
    }

    // ── Serializer ─────────────────────────────────────────────────────────────

    private function serializeFiche(FichePresence $f): array
    {
        return [
            'id'       => $f->getId(),
            'date'     => $f->getDate()->format('Y-m-d'),
            'cloturee' => $f->isCloturee(),
            'seance'   => [
                'id'      => $f->getSeance()->getId(),
                'jour'    => $f->getSeance()->getJour()->value,
                'matiere' => $f->getSeance()->getMatiere()->getIntitule(),
                'classe'  => $f->getSeance()->getClasse()->getNom(),
                'salle'   => $f->getSeance()->getSalle(),
            ],
            'lignes'   => $f->getLignes()->map(function (LignePresence $l) {
                return [
                    'id'      => $l->getId(),
                    'statut'  => $l->getStatut()->value,
                    'motif'   => $l->getMotif(),
                    'etudiant'=> [
                        'id'     => $l->getEtudiant()->getId(),
                        'nom'    => $l->getEtudiant()->getNom(),
                        'prenom' => $l->getEtudiant()->getPrenom(),
                    ],
                ];
            })->toArray(),
        ];
    }
}
