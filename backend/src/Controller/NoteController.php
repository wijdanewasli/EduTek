<?php

namespace App\Controller;

use App\Entity\AnneeAcademique;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\Matiere;
use App\Entity\Note;
use App\Entity\Seance;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/notes', format: 'json')]
class NoteController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    // ── GET /api/notes/options (enseignant) ────────────────────────────────────

    #[Route('/options', name: 'notes_options', methods: ['GET'])]
    public function options(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Enseignant) {
            return $this->json(['error' => 'Réservé aux enseignants.'], Response::HTTP_FORBIDDEN);
        }

        $matieres  = [];
        $etudiants = [];
        foreach ($this->em->getRepository(Seance::class)->findBy(['enseignant' => $user]) as $seance) {
            $matiere = $seance->getMatiere();
            $classe  = $seance->getClasse();
            $matieres[$matiere->getId()] = [
                'id'          => $matiere->getId(),
                'intitule'    => $matiere->getIntitule(),
                'coefficient' => $matiere->getCoefficient(),
            ];
            foreach ($classe->getEtudiants() as $etudiant) {
                $id = $etudiant->getId();
                if (!isset($etudiants[$id])) {
                    $etudiants[$id] = [
                        'id'         => $id,
                        'nom'        => $etudiant->getNom(),
                        'prenom'     => $etudiant->getPrenom(),
                        'classe'     => $classe->getNom(),
                        'matiereIds' => [],
                    ];
                }
                if (!in_array($matiere->getId(), $etudiants[$id]['matiereIds'], true)) {
                    $etudiants[$id]['matiereIds'][] = $matiere->getId();
                }
            }
        }

        return $this->json([
            'matieres'  => array_values($matieres),
            'etudiants' => array_values($etudiants),
        ]);
    }

    // ── POST /api/notes (enseignant) ───────────────────────────────────────────

    #[Route('', name: 'notes_create', methods: ['POST'])]
    public function create(#[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Enseignant) {
            return $this->json(['error' => 'Réservé aux enseignants.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Corps JSON invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $etudiantId  = filter_var($data['etudiantId'] ?? null, FILTER_VALIDATE_INT);
        $matiereId   = filter_var($data['matiereId'] ?? null, FILTER_VALIDATE_INT);
        $score       = filter_var($data['score'] ?? null, FILTER_VALIDATE_FLOAT);
        $coefficient = filter_var($data['coefficient'] ?? 1, FILTER_VALIDATE_FLOAT);
        if (
            $etudiantId === false || $matiereId === false
            || $score === false || $score < 0 || $score > 20
            || $coefficient === false || $coefficient <= 0 || $coefficient > 10
        ) {
            return $this->json(['error' => 'Étudiant, matière, note (0 à 20) et coefficient (0 à 10) valides requis.'], Response::HTTP_BAD_REQUEST);
        }

        $etudiant = $this->em->getRepository(Etudiant::class)->find($etudiantId);
        $matiere  = $this->em->getRepository(Matiere::class)->find($matiereId);
        if (!$etudiant || !$matiere) {
            return $this->json(['error' => 'Étudiant ou matière introuvable.'], Response::HTTP_NOT_FOUND);
        }

        // L'enseignant doit donner cette matière à la classe de l'étudiant.
        $classe  = $etudiant->getClasse();
        $teaches = $classe && $this->em->getRepository(Seance::class)->findOneBy([
            'enseignant' => $user,
            'matiere'    => $matiere,
            'classe'     => $classe,
        ]);
        if (!$teaches) {
            return $this->json(['error' => 'Vous n’enseignez pas cette matière à cet étudiant.'], Response::HTTP_FORBIDDEN);
        }

        $anneeRepo = $this->em->getRepository(AnneeAcademique::class);
        $annee = $anneeRepo->findOneBy(['courante' => true])
            ?? ($anneeRepo->findBy([], ['dateDebut' => 'DESC'], 1)[0] ?? null);
        if (!$annee) {
            return $this->json(['error' => 'Aucune année académique configurée.'], Response::HTTP_BAD_REQUEST);
        }

        $note = (new Note())
            ->setEtudiant($etudiant)
            ->setMatiere($matiere)
            ->setAnnee($annee)
            ->setScore(number_format($score, 2, '.', ''))
            ->setCoefficient(number_format($coefficient, 2, '.', ''))
            ->setSemestre($matiere->getSemestre())
            ->setDateSaisie(new \DateTime());
        $this->em->persist($note);
        $this->em->flush();

        return $this->json(['note' => [
            'id'          => $note->getId(),
            'score'       => $note->getScore(),
            'coefficient' => $note->getCoefficient(),
            'semestre'    => $note->getSemestre(),
            'dateSaisie'  => $note->getDateSaisie()->format('Y-m-d'),
            'matiere'     => ['id' => $matiere->getId(), 'intitule' => $matiere->getIntitule()],
            'annee'       => ['id' => $annee->getId(), 'libelle' => $annee->getLibelle()],
            'etudiant'    => [
                'id'     => $etudiant->getId(),
                'nom'    => $etudiant->getNom(),
                'prenom' => $etudiant->getPrenom(),
            ],
        ]], Response::HTTP_CREATED);
    }
}