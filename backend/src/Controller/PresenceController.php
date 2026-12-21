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
    // Body: { "seanceId": "...", "date": "YYYY-MM-DD",
    //         "lignes": [ { "etudiantId": 12, "statut": "ABSENT", "motif": null }, ... ] }

    #[Route('', name: 'presences_create', methods: ['POST'])]
    public function create(#[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Enseignant) {
            return $this->json(['error' => 'Seuls les enseignants peuvent enregistrer la présence.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);

        if (!is_array($data) || empty($data['seanceId']) || empty($data['date']) || empty($data['lignes'])) {
            return $this->json(['error' => 'seanceId, date et lignes sont requis.'], Response::HTTP_BAD_REQUEST);
        }
        if (!is_array($data['lignes']) || !array_is_list($data['lignes'])) {
            return $this->json(['error' => 'lignes doit être une liste.'], Response::HTTP_BAD_REQUEST);
        }

        $seance = $this->em->getRepository(Seance::class)->find($data['seanceId']);
        if (!$seance) {
            return $this->json(['error' => 'Séance introuvable.'], Response::HTTP_NOT_FOUND);
        }

        if ($seance->getEnseignant()->getId() !== $user->getId()) {
            return $this->json(['error' => 'Cette séance ne vous appartient pas.'], Response::HTTP_FORBIDDEN);
        }

        // Strict YYYY-MM-DD only (before: "tomorrow", "next monday"... were accepted)
        $date   = \DateTime::createFromFormat('!Y-m-d', (string) $data['date']);
        $errs   = \DateTime::getLastErrors();
        if (!$date || ($errs && ($errs['warning_count'] || $errs['error_count']))) {
            return $this->json(['error' => 'Format de date invalide (attendu : AAAA-MM-JJ).'], Response::HTTP_BAD_REQUEST);
        }
        if ($date > new \DateTime('today')) {
            return $this->json(['error' => 'Impossible de saisir la présence pour une date future.'], Response::HTTP_BAD_REQUEST);
        }

        // Check if fiche already exists for this seance+date
        $fiche = $this->em->getRepository(FichePresence::class)
            ->findOneBy(['seance' => $seance, 'date' => $date]);

        if ($fiche && $fiche->isCloturee()) {
            return $this->json(['error' => 'Cette fiche de présence est clôturée.'], Response::HTTP_CONFLICT);
        }

        if (!$fiche) {
            $fiche = new FichePresence();
            $fiche->setSeance($seance);
            $fiche->setDate($date);
            $this->em->persist($fiche);
        }

        $etudiants = $this->em->getRepository(Etudiant::class);
        $classeId  = $seance->getClasse()->getId();
        $errors    = [];
        $saved     = 0;
        $vus       = [];

        foreach ($data['lignes'] as $i => $ligneData) {
            if (!is_array($ligneData) || empty($ligneData['etudiantId'])) {
                $errors[] = "Ligne $i : etudiantId manquant.";
                continue;
            }
            $etudiantId = $ligneData['etudiantId'];

            // Same student twice in one request: keep the first, report the rest
            if (isset($vus[$etudiantId])) {
                $errors[] = "Ligne $i : étudiant $etudiantId en double.";
                continue;
            }
            $vus[$etudiantId] = true;

            $etudiant = $etudiants->find($etudiantId);
            if (!$etudiant) {
                $errors[] = "Ligne $i : étudiant introuvable ($etudiantId).";
                continue;
            }

            // Only students of the séance's class can be marked
            if ($etudiant->getClasse()?->getId() !== $classeId) {
                $errors[] = "Ligne $i : l'étudiant $etudiantId n'appartient pas à la classe de cette séance.";
                continue;
            }

            // Unknown status is an error, not a silent PRESENT
            $statut = StatutPresence::tryFrom(strtoupper((string) ($ligneData['statut'] ?? '')));
            if (!$statut) {
                $errors[] = "Ligne $i : statut invalide (PRESENT, ABSENT, RETARD ou JUSTIFIE).";
                continue;
            }

            // Find or create ligne
            $ligne = null;
            foreach ($fiche->getLignes() as $l) {
                if ($l->getEtudiant()->getId() === $etudiant->getId()) {
                    $ligne = $l;
                    break;
                }
            }

            if (!$ligne) {
                $ligne = new LignePresence();
                $ligne->setEtudiant($etudiant);
                $fiche->addLigne($ligne); // also adds it to $fiche->lignes, so the response includes it
                $this->em->persist($ligne);
            }

            $ligne->setStatut($statut);
            $motif = isset($ligneData['motif']) ? trim((string) $ligneData['motif']) : null;
            $ligne->setMotif($motif !== '' ? $motif : null);
            $saved++;
        }

        if ($saved === 0) {
            // Nothing valid: don't create an empty fiche
            return $this->json([
                'error'  => 'Aucune ligne valide, rien n\'a été enregistré.',
                'errors' => $errors,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->em->flush();

        return $this->json([
            'message' => 'Présence enregistrée.',
            'fiche'   => $this->serializeFiche($fiche),
            'errors'  => $errors,
        ], Response::HTTP_CREATED);
    }

    // ── POST /api/presences/{id}/cloturer ──────────────────────────────────────

    // ── PATCH /api/presences/{id} : l'étudiant justifie sa propre absence ──────

    #[Route('/{id}', name: 'presences_justifier', methods: ['PATCH'])]
    public function justifier(#[CurrentUser] Utilisateur $user, string $id, Request $request): JsonResponse
    {
        $ligne = $this->em->getRepository(LignePresence::class)->find($id);
        if (!$ligne || !$user instanceof Etudiant || $ligne->getEtudiant()->getId() !== $user->getId()) {
            return $this->json(['error' => 'Présence introuvable.'], Response::HTTP_NOT_FOUND);
        }
        if ($ligne->getFichePresence()->isCloturee()) {
            return $this->json(['error' => 'Cette fiche de présence est clôturée.'], Response::HTTP_CONFLICT);
        }
        if ($ligne->getStatut() !== StatutPresence::ABSENT) {
            return $this->json(['error' => 'Seule une absence peut être justifiée.'], Response::HTTP_CONFLICT);
        }

        $data = json_decode($request->getContent(), true);
        $motif = is_array($data) && is_string($data['motif'] ?? null) ? trim($data['motif']) : '';
        if ($motif === '' || mb_strlen($motif) > 500) {
            return $this->json(['error' => 'Le motif est requis (500 caractères maximum).'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $ligne->setMotif($motif)->setStatut(StatutPresence::JUSTIFIE);
        $this->em->flush();

        return $this->json(['message' => 'Absence justifiée.']);
    }

    #[Route('/{id}/cloturer', name: 'presences_cloturer', methods: ['POST'])]
    public function cloturer(#[CurrentUser] Utilisateur $user, string $id): JsonResponse
    {
        $fiche = $this->em->getRepository(FichePresence::class)->find($id);
        if (!$fiche) {
            return $this->json(['error' => 'Fiche introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $estProprietaire = $user instanceof Enseignant
            && $fiche->getSeance()->getEnseignant()->getId() === $user->getId();

        if (!$estProprietaire && !$user instanceof Administrateur) {
            return $this->json(['error' => 'Accès non autorisé.'], Response::HTTP_FORBIDDEN);
        }

        $fiche->setCloturee(true);
        $this->em->flush();

        return $this->json(['message' => 'Fiche clôturée.', 'fiche' => $this->serializeFiche($fiche)]);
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
