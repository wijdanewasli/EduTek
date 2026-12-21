<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\Devoir;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\Note;
use App\Entity\Quiz;
use App\Entity\SoumissionDevoir;
use App\Entity\TentativeQuiz;
use App\Entity\Utilisateur;
use App\Enum\StatutQuiz;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api', format: 'json')]
class EvaluationController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    // ── GET /api/notes ─────────────────────────────────────────────────────────

    #[Route('/notes', name: 'notes_list', methods: ['GET'])]
    public function notes(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()
            ->select('n', 'e', 'm', 'a')
            ->from(Note::class, 'n')
            ->join('n.etudiant', 'e')
            ->join('n.matiere', 'm')
            ->join('n.annee', 'a')
            ->orderBy('n.dateSaisie', 'DESC');

        if ($user instanceof Etudiant) {
            // A student only sees their own notes
            $qb->where('n.etudiant = :me')->setParameter('me', $user);
        } elseif ($user instanceof Enseignant) {
            // A teacher only sees notes of a subject they teach, for students of a class they teach it to
            $qb->where(
                'EXISTS (SELECT c.id FROM ' . \App\Entity\Cours::class . ' c
                         WHERE c.enseignant = :me AND c.matiere = n.matiere AND c.classe = e.classe)'
            )->setParameter('me', $user);
        } elseif (!$user instanceof Administrateur) {
            return $this->json(['error' => 'Accès non autorisé.'], Response::HTTP_FORBIDDEN);
        }
        // Administrateur: no filter, sees everything

        $notes = $qb->getQuery()->getResult();

        return $this->json([
            'notes' => array_map(function (Note $n) {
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
            }, $notes),
        ]);
    }

    // ── GET /api/devoirs ───────────────────────────────────────────────────────

    #[Route('/devoirs', name: 'devoirs_list', methods: ['GET'])]
    public function devoirs(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        if ($user instanceof Etudiant) {
            // A student without a class has no devoirs yet
            if (!$user->getClasse()) {
                return $this->json(['devoirs' => []]);
            }

            // Published devoirs of published, non-archived courses of the student's class
            $devoirs = $this->em->createQueryBuilder()
                ->select('d', 'c')
                ->from(Devoir::class, 'd')
                ->join('d.cours', 'c')
                ->where('c.classe = :classe')
                ->andWhere('d.publie = true')
                ->andWhere('c.publie = true')
                ->andWhere('c.archive = false')
                ->setParameter('classe', $user->getClasse())
                ->orderBy('d.dateLimite', 'ASC')
                ->getQuery()
                ->getResult();

            // Load this student's submissions for these devoirs in one query (no N+1)
            $soumissions = [];
            if ($devoirs) {
                $rows = $this->em->createQueryBuilder()
                    ->select('s')
                    ->from(SoumissionDevoir::class, 's')
                    ->where('s.etudiant = :me')
                    ->andWhere('s.devoir IN (:devoirs)')
                    ->setParameter('me', $user)
                    ->setParameter('devoirs', $devoirs)
                    ->getQuery()
                    ->getResult();
                foreach ($rows as $s) {
                    $soumissions[$s->getDevoir()->getId()] = $s;
                }
            }

            return $this->json([
                'devoirs' => array_map(function (Devoir $d) use ($soumissions) {
                    $s = $soumissions[$d->getId()] ?? null;
                    $submission = $s ? [
                        'id'        => $s->getId(),
                        'fichier'   => $s->getFichier(),
                        'dateDepot' => $s->getDateDepot()->format('Y-m-d H:i'),
                        'estRetard' => $s->isEnRetard(),
                        'note'      => $s->getNote(),
                        'commentaire' => $s->getCommentaireEnseignant(),
                    ] : null;
                    return $this->serializeDevoir($d, $submission);
                }, $devoirs),
            ]);
        }

        if ($user instanceof Enseignant || $user instanceof Administrateur) {
            $qb = $this->em->createQueryBuilder()
                ->select('d', 'c')
                ->from(Devoir::class, 'd')
                ->join('d.cours', 'c')
                ->orderBy('d.dateLimite', 'DESC');

            // A teacher only sees devoirs of their own courses; an admin sees all
            if ($user instanceof Enseignant) {
                $qb->where('c.enseignant = :enseignant')->setParameter('enseignant', $user);
            }

            return $this->json([
                'devoirs' => array_map(fn (Devoir $d) => $this->serializeDevoir($d), $qb->getQuery()->getResult()),
            ]);
        }

        return $this->json(['error' => 'Accès non autorisé.'], Response::HTTP_FORBIDDEN);
    }

    // ── GET /api/quiz ──────────────────────────────────────────────────────────

    #[Route('/quiz', name: 'quiz_list', methods: ['GET'])]
    public function quiz(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()
            ->select('q', 'c')
            ->from(Quiz::class, 'q')
            ->join('q.cours', 'c')
            ->orderBy('q.dateLimite', 'ASC');

        if ($user instanceof Etudiant) {
            // A student without a class sees nothing (before: fell through to findAll())
            if (!$user->getClasse()) {
                return $this->json(['quizzes' => []]);
            }
            // Only published quizzes of published, non-archived courses of their class
            $qb->where('c.classe = :classe')
               ->andWhere('q.statut = :publie')
               ->andWhere('c.publie = true')
               ->andWhere('c.archive = false')
               ->setParameter('classe', $user->getClasse())
               ->setParameter('publie', StatutQuiz::PUBLIE);
        } elseif ($user instanceof Enseignant) {
            $qb->where('c.enseignant = :enseignant')->setParameter('enseignant', $user);
        } elseif (!$user instanceof Administrateur) {
            return $this->json(['error' => 'Accès non autorisé.'], Response::HTTP_FORBIDDEN);
        }

        /** @var Quiz[] $quizzes */
        $quizzes = $qb->getQuery()->getResult();

        // Question counts in one query instead of one per quiz
        $nbQuestions = [];
        if ($quizzes) {
            $rows = $this->em->createQuery(
                'SELECT IDENTITY(qq.quiz) AS quizId, COUNT(qq.id) AS nb
                 FROM ' . \App\Entity\QuestionQuiz::class . ' qq
                 WHERE qq.quiz IN (:quizzes) GROUP BY qq.quiz'
            )->setParameter('quizzes', $quizzes)->getArrayResult();
            foreach ($rows as $r) {
                $nbQuestions[$r['quizId']] = (int) $r['nb'];
            }
        }

        // The student's own attempts in one query
        $tentatives = [];
        if ($user instanceof Etudiant && $quizzes) {
            $rows = $this->em->createQueryBuilder()
                ->select('t')
                ->from(TentativeQuiz::class, 't')
                ->where('t.etudiant = :me')
                ->andWhere('t.quiz IN (:quizzes)')
                ->setParameter('me', $user)
                ->setParameter('quizzes', $quizzes)
                ->orderBy('t.dateDebut', 'ASC')
                ->getQuery()
                ->getResult();
            foreach ($rows as $t) {
                $tentatives[$t->getQuiz()->getId()][] = [
                    'id'        => $t->getId(),
                    'dateDebut' => $t->getDateDebut()->format('Y-m-d H:i'),
                    'dateFin'   => $t->getDateFin()?->format('Y-m-d H:i'),
                    'noteSur20' => $t->getNoteSur20(),
                ];
            }
        }

        return $this->json([
            'quizzes' => array_map(fn (Quiz $q) => [
                'id'              => $q->getId(),
                'titre'           => $q->getTitre(),
                'statut'          => $q->getStatut()->value,
                'dureeMinutes'    => $q->getDureeMinutes(),
                'dateLimite'      => $q->getDateLimite()?->format('Y-m-d H:i'),
                'cours'           => ['id' => $q->getCours()->getId(), 'intitule' => $q->getCours()->getIntitule()],
                'nombreQuestions' => $nbQuestions[$q->getId()] ?? 0,
                'tentatives'      => $tentatives[$q->getId()] ?? [],
            ], $quizzes),
        ]);
    }

    // ── Helper ─────────────────────────────────────────────────────────────────

    private function serializeDevoir(Devoir $d, ?array $submission = null): array
    {
        return [
            'id'         => $d->getId(),
            'titre'      => $d->getTitre(),
            'consigne'   => $d->getConsigne(),
            'bareme'     => $d->getBareme(),
            'dateLimite' => $d->getDateLimite()?->format('Y-m-d H:i'),
            'publie'     => $d->isPublie(),
            'ouvert'     => $d->estOuvert(),
            'cours'      => ['id' => $d->getCours()->getId(), 'intitule' => $d->getCours()->getIntitule()],
            'soumission' => $submission,
        ];
    }
}
