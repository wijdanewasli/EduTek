<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\AnneeAcademique;
use App\Entity\Cours;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\Matiere;
use App\Entity\Note;
use App\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Entering, correcting and deleting grades.
 *
 * POST   /api/notes        enter grades for one subject (one or many students)
 * PATCH  /api/notes/{id}   correct one grade
 * DELETE /api/notes/{id}   delete one grade
 */
#[Route('/api/notes', format: 'json')]
class NoteController extends AbstractApiController
{
    private const NOTE_MAX = 20.0;

    /**
     * Body:
     * {
     *   "matiereId": 3,
     *   "anneeId": 1,            // optional, defaults to the current academic year
     *   "semestre": 1,           // optional, defaults to the subject's semester
     *   "coefficient": 1,        // optional, defaults to 1
     *   "notes": [ { "etudiantId": 12, "score": 14.5 }, ... ]
     * }
     * A student who already has a grade for this subject/year/semester gets it updated
     * instead of a duplicate. Nothing is saved if any line is invalid.
     */
    #[Route('', name: 'notes_create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Enseignant && !$user instanceof Administrateur) {
            return $this->forbidden('Seuls les enseignants et administrateurs peuvent saisir des notes.');
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }

        $errors = [];

        $matiere = null;
        $matiereId = $this->parseInt($data['matiereId'] ?? null);
        if ($matiereId === null || !($matiere = $this->em->find(Matiere::class, $matiereId))) {
            $errors['matiereId'] = 'Matière introuvable.';
        }

        $annee = null;
        if (isset($data['anneeId'])) {
            $anneeId = $this->parseInt($data['anneeId']);
            $annee = $anneeId !== null ? $this->em->find(AnneeAcademique::class, $anneeId) : null;
            if (!$annee) {
                $errors['anneeId'] = 'Année académique introuvable.';
            }
        } else {
            $annee = $this->em->getRepository(AnneeAcademique::class)->findOneBy(['courante' => true]);
            if (!$annee) {
                $errors['anneeId'] = "Aucune année académique courante : précisez anneeId.";
            }
        }

        $semestre = isset($data['semestre']) ? $this->parseInt($data['semestre']) : $matiere?->getSemestre();
        if ($semestre === null || $semestre < 1 || $semestre > 2) {
            $errors['semestre'] = 'Le semestre doit valoir 1 ou 2.';
        }

        $coefficient = isset($data['coefficient']) ? $this->parseNumber($data['coefficient']) : 1.0;
        if ($coefficient === null || $coefficient <= 0 || $coefficient > 99) {
            $errors['coefficient'] = 'Le coefficient doit être un nombre positif.';
        }

        $lignes = $data['notes'] ?? null;
        if (!is_array($lignes) || $lignes === [] || !array_is_list($lignes)) {
            $errors['notes'] = 'Envoyez au moins une note dans "notes".';
            $lignes = [];
        }

        if ($errors) {
            return $this->validation($errors);
        }

        // Classes in which this teacher teaches this subject
        $classesAutorisees = null; // null = admin, every class allowed
        if ($user instanceof Enseignant) {
            $rows = $this->em->createQuery(
                'SELECT DISTINCT IDENTITY(c.classe) AS classeId FROM ' . Cours::class . ' c
                 WHERE c.enseignant = :me AND c.matiere = :matiere'
            )->setParameter('me', $user)->setParameter('matiere', $matiere)->getArrayResult();
            $classesAutorisees = array_map(fn ($r) => (int) $r['classeId'], $rows);
            if (!$classesAutorisees) {
                return $this->forbidden("Vous n'enseignez pas cette matière.");
            }
        }

        // Load all students in one query
        $ids = [];
        foreach ($lignes as $l) {
            if (is_array($l) && ($id = $this->parseInt($l['etudiantId'] ?? null)) !== null) {
                $ids[] = $id;
            }
        }
        $etudiants = [];
        if ($ids) {
            foreach ($this->em->getRepository(Etudiant::class)->findBy(['id' => array_unique($ids)]) as $e) {
                $etudiants[$e->getId()] = $e;
            }
        }

        // Existing grades for these students, to update instead of duplicating
        $existantes = [];
        if ($etudiants) {
            $rows = $this->em->createQueryBuilder()
                ->select('n')->from(Note::class, 'n')
                ->where('n.matiere = :matiere AND n.annee = :annee AND n.semestre = :semestre')
                ->andWhere('n.etudiant IN (:etudiants)')
                ->setParameter('matiere', $matiere)->setParameter('annee', $annee)
                ->setParameter('semestre', $semestre)->setParameter('etudiants', array_values($etudiants))
                ->getQuery()->getResult();
            foreach ($rows as $n) {
                $existantes[$n->getEtudiant()->getId()] = $n;
            }
        }

        $vus = [];
        $aEnregistrer = [];
        foreach ($lignes as $i => $l) {
            $id = is_array($l) ? $this->parseInt($l['etudiantId'] ?? null) : null;
            $etudiant = $id !== null ? ($etudiants[$id] ?? null) : null;
            if (!$etudiant) {
                $errors["notes[$i].etudiantId"] = 'Étudiant introuvable.';
                continue;
            }
            if (isset($vus[$id])) {
                $errors["notes[$i].etudiantId"] = 'Étudiant présent deux fois.';
                continue;
            }
            $vus[$id] = true;
            if ($classesAutorisees !== null && !in_array($etudiant->getClasse()?->getId(), $classesAutorisees, true)) {
                $errors["notes[$i].etudiantId"] = "Cet étudiant n'est pas dans une classe où vous enseignez cette matière.";
                continue;
            }
            $score = $this->parseNumber($l['score'] ?? null);
            if ($score === null || $score < 0 || $score > self::NOTE_MAX) {
                $errors["notes[$i].score"] = 'La note doit être comprise entre 0 et 20.';
                continue;
            }
            $aEnregistrer[] = [$etudiant, $score];
        }

        if ($errors) {
            return $this->validation($errors);
        }

        $creees = 0;
        $modifiees = 0;
        $resultat = [];
        foreach ($aEnregistrer as [$etudiant, $score]) {
            $note = $existantes[$etudiant->getId()] ?? null;
            if ($note) {
                $modifiees++;
            } else {
                $note = (new Note())
                    ->setEtudiant($etudiant)
                    ->setMatiere($matiere)
                    ->setAnnee($annee)
                    ->setSemestre($semestre);
                $this->em->persist($note);
                $creees++;
            }
            $note->setScore($this->decimal($score))
                 ->setCoefficient($this->decimal($coefficient))
                 ->setDateSaisie(new \DateTime());
            $resultat[] = $this->serialize($note);
        }
        $this->em->flush();

        return $this->json([
            'creees'    => $creees,
            'modifiees' => $modifiees,
            'notes'     => $resultat,
        ], $creees > 0 ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /** Body: { "score": 15, "coefficient": 2 } (both optional) */
    #[Route('/{id}', name: 'notes_update', methods: ['PATCH'])]
    public function update(string $id, Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $note = $this->em->find(Note::class, $id);
        if (!$note) {
            return $this->notFound('Note introuvable.');
        }
        if (!$this->peutGererNote($user, $note)) {
            return $this->forbidden();
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }

        $errors = [];
        if (array_key_exists('score', $data)) {
            $score = $this->parseNumber($data['score']);
            if ($score === null || $score < 0 || $score > self::NOTE_MAX) {
                $errors['score'] = 'La note doit être comprise entre 0 et 20.';
            } else {
                $note->setScore($this->decimal($score));
            }
        }
        if (array_key_exists('coefficient', $data)) {
            $coef = $this->parseNumber($data['coefficient']);
            if ($coef === null || $coef <= 0 || $coef > 99) {
                $errors['coefficient'] = 'Le coefficient doit être un nombre positif.';
            } else {
                $note->setCoefficient($this->decimal($coef));
            }
        }
        if ($errors) {
            $this->em->refresh($note);
            return $this->validation($errors);
        }

        $note->setDateSaisie(new \DateTime());
        $this->em->flush();

        return $this->json(['note' => $this->serialize($note)]);
    }

    #[Route('/{id}', name: 'notes_delete', methods: ['DELETE'])]
    public function delete(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $note = $this->em->find(Note::class, $id);
        if (!$note) {
            return $this->notFound('Note introuvable.');
        }
        if (!$this->peutGererNote($user, $note)) {
            return $this->forbidden();
        }
        $this->em->remove($note);
        $this->em->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    /** Admin, or a teacher who teaches this subject to this student's class. */
    private function peutGererNote(Utilisateur $user, Note $note): bool
    {
        if ($user instanceof Administrateur) {
            return true;
        }
        if (!$user instanceof Enseignant || !$note->getEtudiant()->getClasse()) {
            return false;
        }
        return (bool) $this->em->getRepository(Cours::class)->findOneBy([
            'enseignant' => $user,
            'matiere'    => $note->getMatiere(),
            'classe'     => $note->getEtudiant()->getClasse(),
        ]);
    }

    private function decimal(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    private function serialize(Note $n): array
    {
        return [
            'id'          => $n->getId(),
            'score'       => $n->getScore(),
            'coefficient' => $n->getCoefficient(),
            'semestre'    => $n->getSemestre(),
            'dateSaisie'  => $n->getDateSaisie()->format('Y-m-d'),
            'matiere'     => ['id' => $n->getMatiere()->getId(), 'intitule' => $n->getMatiere()->getIntitule()],
            'annee'       => ['id' => $n->getAnnee()->getId(), 'libelle' => $n->getAnnee()->getLibelle()],
            'etudiant'    => [
                'id'     => $n->getEtudiant()->getId(),
                'nom'    => $n->getEtudiant()->getNom(),
                'prenom' => $n->getEtudiant()->getPrenom(),
            ],
        ];
    }
}
