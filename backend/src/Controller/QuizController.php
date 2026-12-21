<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\Cours;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\QuestionQuiz;
use App\Entity\Quiz;
use App\Entity\TentativeQuiz;
use App\Entity\Utilisateur;
use App\Enum\StatutQuiz;
use App\Enum\TypeQuestion;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Creating quizzes and taking them.
 *
 * Teacher / admin:
 *   POST   /api/quiz                    create (with its questions)
 *   PATCH  /api/quiz/{id}               edit; questions can only be replaced while nobody has started it
 *   POST   /api/quiz/{id}/publier       publish
 *   DELETE /api/quiz/{id}               delete (only when nobody has started it)
 *   GET    /api/quiz/{id}/tentatives    results of every student of the class
 * Everyone:
 *   GET    /api/quiz/{id}               detail; students never get the answers before the deadline
 * Student:
 *   POST   /api/quiz/{id}/tentatives    start (or resume) their single attempt
 *   POST   /api/tentatives/{id}/soumettre   send answers, get the grade
 */
#[Route('/api', format: 'json')]
class QuizController extends AbstractApiController
{
    /** Extra time accepted after the timer ends, for network lag. */
    private const MARGE_SECONDES = 60;

    // ── Teacher side ───────────────────────────────────────────────────────────

    /**
     * Body:
     * {
     *   "coursId": 1, "titre": "Quiz SQL", "dureeMinutes": 20, "dateLimite": "2027-01-20T23:59",
     *   "statut": "BROUILLON" | "PUBLIE",
     *   "questions": [
     *     { "enonce": "...", "type": "QCM", "options": ["A","B","C"], "reponseCorrecte": "B", "points": 2 },
     *     { "enonce": "...", "type": "VRAI_FAUX", "reponseCorrecte": "VRAI" },
     *     { "enonce": "...", "type": "REPONSE_COURTE", "reponseCorrecte": "SELECT|select" }
     *   ]
     * }
     * REPONSE_COURTE: several accepted answers can be separated with "|".
     * Case, accents and extra spaces are ignored when grading.
     */
    #[Route('/quiz', name: 'quiz_create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Enseignant && !$user instanceof Administrateur) {
            return $this->forbidden('Seuls les enseignants peuvent créer un quiz.');
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }

        $coursId = $this->parseInt($data['coursId'] ?? null);
        $cours = $coursId !== null ? $this->em->find(Cours::class, $coursId) : null;
        if (!$cours) {
            return $this->validation(['coursId' => 'Cours introuvable.']);
        }
        if (!$this->peutGererCours($user, $cours)) {
            return $this->forbidden('Ce cours ne vous appartient pas.');
        }

        $quiz = (new Quiz())->setCours($cours)->setStatut(StatutQuiz::BROUILLON);
        $errors = $this->appliquer($quiz, $data, true);

        $questions = [];
        $errors += $this->construireQuestions($data['questions'] ?? [], $questions);

        $statut = $this->lireStatut($data, $errors);
        if ($statut === StatutQuiz::PUBLIE && !$questions) {
            $errors['statut'] = 'Ajoutez au moins une question avant de publier.';
        }
        if ($errors) {
            return $this->validation($errors);
        }
        $quiz->setStatut($statut ?? StatutQuiz::BROUILLON);

        $this->em->persist($quiz);
        foreach ($questions as $q) {
            $q->setQuiz($quiz);
            $quiz->getQuestions()->add($q);
            $this->em->persist($q);
        }
        $this->em->flush();

        return $this->json(['quiz' => $this->serialize($quiz, true)], Response::HTTP_CREATED);
    }

    #[Route('/quiz/{id}', name: 'quiz_update', methods: ['PATCH'])]
    public function update(string $id, Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $quiz = $this->em->find(Quiz::class, $id);
        if (!$quiz) {
            return $this->notFound('Quiz introuvable.');
        }
        if (!$this->peutGererCours($user, $quiz->getCours())) {
            return $this->forbidden();
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }

        $errors = $this->appliquer($quiz, $data, false);

        $nouvelles = null;
        if (array_key_exists('questions', $data)) {
            if ($quiz->getTentatives()->count() > 0) {
                $this->em->refresh($quiz);
                return $this->error('Des étudiants ont déjà commencé ce quiz : ses questions ne peuvent plus changer.', Response::HTTP_CONFLICT);
            }
            $nouvelles = [];
            $errors += $this->construireQuestions($data['questions'], $nouvelles);
        }

        $statut = $this->lireStatut($data, $errors);
        $nbQuestions = $nouvelles !== null ? count($nouvelles) : $quiz->getQuestions()->count();
        if (($statut ?? $quiz->getStatut()) === StatutQuiz::PUBLIE && $nbQuestions === 0) {
            $errors['statut'] = 'Un quiz publié doit avoir au moins une question.';
        }
        if ($statut === StatutQuiz::BROUILLON && $quiz->getTentatives()->count() > 0) {
            $errors['statut'] = 'Des étudiants ont déjà commencé ce quiz : il ne peut plus repasser en brouillon.';
        }
        if ($errors) {
            $this->em->refresh($quiz);
            return $this->validation($errors);
        }
        if ($statut) {
            $quiz->setStatut($statut);
        }

        if ($nouvelles !== null) {
            foreach ($quiz->getQuestions()->toArray() as $ancienne) {
                $quiz->getQuestions()->removeElement($ancienne);
                $this->em->remove($ancienne);
            }
            foreach ($nouvelles as $q) {
                $q->setQuiz($quiz);
                $quiz->getQuestions()->add($q);
                $this->em->persist($q);
            }
        }
        $this->em->flush();

        return $this->json(['quiz' => $this->serialize($quiz, true)]);
    }

    #[Route('/quiz/{id}/publier', name: 'quiz_publier', methods: ['POST'])]
    public function publier(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $quiz = $this->em->find(Quiz::class, $id);
        if (!$quiz) {
            return $this->notFound('Quiz introuvable.');
        }
        if (!$this->peutGererCours($user, $quiz->getCours())) {
            return $this->forbidden();
        }
        if ($quiz->getQuestions()->count() === 0) {
            return $this->validation(['questions' => 'Ajoutez au moins une question avant de publier.']);
        }
        $quiz->setStatut(StatutQuiz::PUBLIE);
        $this->em->flush();

        return $this->json(['quiz' => $this->serialize($quiz, true)]);
    }

    #[Route('/quiz/{id}', name: 'quiz_delete', methods: ['DELETE'])]
    public function delete(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $quiz = $this->em->find(Quiz::class, $id);
        if (!$quiz) {
            return $this->notFound('Quiz introuvable.');
        }
        if (!$this->peutGererCours($user, $quiz->getCours())) {
            return $this->forbidden();
        }
        if ($quiz->getTentatives()->count() > 0) {
            return $this->error('Des étudiants ont déjà passé ce quiz : le supprimer effacerait leurs notes.', Response::HTTP_CONFLICT);
        }
        $this->em->remove($quiz);
        $this->em->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/quiz/{id}/tentatives', name: 'quiz_resultats', methods: ['GET'])]
    public function resultats(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $quiz = $this->em->find(Quiz::class, $id);
        if (!$quiz) {
            return $this->notFound('Quiz introuvable.');
        }
        if (!$this->peutGererCours($user, $quiz->getCours())) {
            return $this->forbidden();
        }

        $parEtudiant = [];
        foreach ($quiz->getTentatives() as $t) {
            $this->cloturerSiExpiree($t);
            $parEtudiant[$t->getEtudiant()->getId()] = $t;
        }
        $this->em->flush();

        $lignes = [];
        foreach ($this->em->getRepository(Etudiant::class)->findBy(['classe' => $quiz->getCours()->getClasse()], ['nom' => 'ASC', 'prenom' => 'ASC']) as $e) {
            $t = $parEtudiant[$e->getId()] ?? null;
            unset($parEtudiant[$e->getId()]);
            $lignes[] = ['etudiant' => ['id' => $e->getId(), 'nom' => $e->getNom(), 'prenom' => $e->getPrenom()], 'tentative' => $t ? $this->serializeTentative($t) : null];
        }
        foreach ($parEtudiant as $t) {
            $e = $t->getEtudiant();
            $lignes[] = ['etudiant' => ['id' => $e->getId(), 'nom' => $e->getNom(), 'prenom' => $e->getPrenom()], 'tentative' => $this->serializeTentative($t)];
        }

        $notes = array_values(array_filter(array_map(fn ($l) => $l['tentative']['noteSur20'] ?? null, $lignes), fn ($n) => $n !== null));
        return $this->json([
            'quiz' => $this->serialize($quiz, false),
            'statistiques' => [
                'effectif'  => count($lignes),
                'termines'  => count($notes),
                'moyenne'   => $notes ? round(array_sum(array_map('floatval', $notes)) / count($notes), 2) : null,
            ],
            'etudiants' => $lignes,
        ]);
    }

    // ── Detail (everyone) ──────────────────────────────────────────────────────

    #[Route('/quiz/{id}', name: 'quiz_detail', methods: ['GET'])]
    public function detail(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $quiz = $this->em->find(Quiz::class, $id);
        if (!$quiz) {
            return $this->notFound('Quiz introuvable.');
        }
        if ($user instanceof Etudiant) {
            if (!$this->etudiantVoitQuiz($user, $quiz)) {
                return $this->notFound('Quiz introuvable.');
            }
            $t = $this->em->getRepository(TentativeQuiz::class)->findOneBy(['quiz' => $quiz, 'etudiant' => $user]);
            if ($t && $this->cloturerSiExpiree($t)) {
                $this->em->flush();
            }
            $termine = $t?->getDateFin() !== null;
            // Answers are shown only once the attempt is over AND the deadline has passed,
            // so students can't pass them on to classmates who haven't taken it yet.
            $correction = $termine && $this->dateLimitePassee($quiz);
            return $this->json([
                'quiz' => $this->serialize($quiz, $correction, $correction ? $t : null) + [
                    'tentative'         => $t ? $this->serializeTentative($t) : null,
                    'correctionVisible' => $correction,
                ],
            ]);
        }
        if (!$this->peutGererCours($user, $quiz->getCours())) {
            return $this->forbidden();
        }
        return $this->json(['quiz' => $this->serialize($quiz, true) + ['nombreTentatives' => $quiz->getTentatives()->count()]]);
    }

    // ── Student side ───────────────────────────────────────────────────────────

    #[Route('/quiz/{id}/tentatives', name: 'quiz_commencer', methods: ['POST'])]
    public function commencer(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Etudiant) {
            return $this->forbidden('Seuls les étudiants peuvent passer un quiz.');
        }
        $quiz = $this->em->find(Quiz::class, $id);
        if (!$quiz || !$this->etudiantVoitQuiz($user, $quiz)) {
            return $this->notFound('Quiz introuvable.');
        }

        $t = $this->em->getRepository(TentativeQuiz::class)->findOneBy(['quiz' => $quiz, 'etudiant' => $user]);
        if ($t) {
            if ($this->cloturerSiExpiree($t)) {
                $this->em->flush();
            }
            if ($t->getDateFin() !== null) {
                return $this->error('Vous avez déjà passé ce quiz.', Response::HTTP_CONFLICT, ['tentative' => $this->serializeTentative($t)]);
            }
            // Unfinished attempt still running: resume it with the same timer
            return $this->json($this->reponseTentativeEnCours($quiz, $t));
        }

        if ($this->dateLimitePassee($quiz)) {
            return $this->error('La date limite de ce quiz est passée.', Response::HTTP_CONFLICT);
        }

        $t = (new TentativeQuiz())->setQuiz($quiz)->setEtudiant($user)->setReponses([]);
        $this->em->persist($t);
        $this->em->flush();

        return $this->json($this->reponseTentativeEnCours($quiz, $t), Response::HTTP_CREATED);
    }

    /** Body: { "reponses": { "<questionId>": "B", "<questionId>": "VRAI", ... } } */
    #[Route('/tentatives/{id}/soumettre', name: 'tentatives_soumettre', methods: ['POST'])]
    public function soumettre(string $id, Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $t = $this->em->find(TentativeQuiz::class, $id);
        if (!$t || !$user instanceof Etudiant || $t->getEtudiant()->getId() !== $user->getId()) {
            return $this->notFound('Tentative introuvable.');
        }
        if ($t->getDateFin() !== null) {
            return $this->error('Cette tentative est déjà terminée.', Response::HTTP_CONFLICT, ['tentative' => $this->serializeTentative($t)]);
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }
        $reponses = $data['reponses'] ?? [];
        if (!is_array($reponses)) {
            return $this->validation(['reponses' => 'reponses doit être un objet { questionId: réponse }.']);
        }

        $quiz = $t->getQuiz();
        $maintenant = new \DateTime();
        if ($maintenant > $this->finAutorisee($t)) {
            // Time is up: answers sent too late are ignored, the attempt is closed with what was saved
            $this->terminer($t, $t->getReponses() ?? [], $this->finPrevue($t));
            $this->em->flush();
            return $this->error('Le temps est écoulé : vos réponses n\'ont pas été prises en compte.', Response::HTTP_CONFLICT, ['tentative' => $this->serializeTentative($t)]);
        }

        // Keep only answers to questions of this quiz
        $valides = [];
        foreach ($quiz->getQuestions() as $q) {
            if (array_key_exists($q->getId(), $reponses) && (is_scalar($reponses[$q->getId()]))) {
                $valides[$q->getId()] = (string) $reponses[$q->getId()];
            }
        }
        $this->terminer($t, $valides, $maintenant);
        $this->em->flush();

        return $this->json(['tentative' => $this->serializeTentative($t)]);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function appliquer(Quiz $quiz, array $data, bool $creation): array
    {
        $errors = [];
        if ($creation || array_key_exists('titre', $data)) {
            $titre = is_string($data['titre'] ?? null) ? trim($data['titre']) : '';
            if ($titre === '' || mb_strlen($titre) > 200) {
                $errors['titre'] = 'Le titre est obligatoire (200 caractères max).';
            } else {
                $quiz->setTitre($titre);
            }
        }
        if (array_key_exists('dureeMinutes', $data)) {
            $duree = $this->parseInt($data['dureeMinutes']);
            if ($duree === null || $duree < 1 || $duree > 300) {
                $errors['dureeMinutes'] = 'La durée doit être comprise entre 1 et 300 minutes.';
            } else {
                $quiz->setDureeMinutes($duree);
            }
        }
        if (array_key_exists('dateLimite', $data)) {
            if ($data['dateLimite'] === null) {
                $quiz->setDateLimite(null);
            } else {
                $date = $this->parseDate($data['dateLimite']);
                if (!$date) {
                    $errors['dateLimite'] = 'Date limite invalide (format attendu : 2027-01-20T23:59).';
                } elseif ($date <= new \DateTimeImmutable()) {
                    $errors['dateLimite'] = 'La date limite doit être dans le futur.';
                } else {
                    $quiz->setDateLimite(\DateTime::createFromImmutable($date));
                }
            }
        }
        return $errors;
    }

    private function lireStatut(array $data, array &$errors): ?StatutQuiz
    {
        if (!array_key_exists('statut', $data)) {
            return null;
        }
        $statut = is_string($data['statut']) ? StatutQuiz::tryFrom(strtoupper($data['statut'])) : null;
        if (!$statut) {
            $errors['statut'] = 'Statut invalide (BROUILLON ou PUBLIE).';
        }
        return $statut;
    }

    /** @param QuestionQuiz[] $out */
    private function construireQuestions(mixed $liste, array &$out): array
    {
        if (!is_array($liste) || !array_is_list($liste)) {
            return ['questions' => 'questions doit être une liste.'];
        }
        $errors = [];
        foreach ($liste as $i => $d) {
            $p = "questions[$i]";
            if (!is_array($d)) {
                $errors[$p] = 'Question invalide.';
                continue;
            }
            $enonce = is_string($d['enonce'] ?? null) ? trim($d['enonce']) : '';
            if ($enonce === '') {
                $errors["$p.enonce"] = "L'énoncé est obligatoire.";
            }
            $type = is_string($d['type'] ?? null) ? TypeQuestion::tryFrom(strtoupper($d['type'])) : null;
            if (!$type) {
                $errors["$p.type"] = 'Type invalide (QCM, VRAI_FAUX ou REPONSE_COURTE).';
                continue;
            }
            $points = array_key_exists('points', $d) ? $this->parseNumber($d['points']) : 1.0;
            if ($points === null || $points <= 0 || $points > 99) {
                $errors["$p.points"] = 'Les points doivent être un nombre positif.';
            }

            $reponse = $d['reponseCorrecte'] ?? null;
            $options = null;
            switch ($type) {
                case TypeQuestion::QCM:
                    $options = $d['options'] ?? null;
                    if (!is_array($options) || !array_is_list($options) || count($options) < 2) {
                        $errors["$p.options"] = 'Un QCM doit avoir au moins 2 options.';
                        break;
                    }
                    $options = array_map(fn ($o) => is_scalar($o) ? trim((string) $o) : '', $options);
                    if (in_array('', $options, true) || count(array_unique($options)) !== count($options)) {
                        $errors["$p.options"] = 'Les options doivent être non vides et toutes différentes.';
                        break;
                    }
                    if (!is_scalar($reponse) || !in_array(trim((string) $reponse), $options, true)) {
                        $errors["$p.reponseCorrecte"] = 'La bonne réponse doit être une des options.';
                        break;
                    }
                    $reponse = trim((string) $reponse);
                    break;
                case TypeQuestion::VRAI_FAUX:
                    $reponse = $this->normaliserVraiFaux($reponse);
                    if ($reponse === null) {
                        $errors["$p.reponseCorrecte"] = 'La bonne réponse doit être VRAI ou FAUX.';
                    }
                    break;
                case TypeQuestion::REPONSE_COURTE:
                    if (!is_scalar($reponse) || trim((string) $reponse) === '') {
                        $errors["$p.reponseCorrecte"] = 'La bonne réponse est obligatoire.';
                    } else {
                        $reponse = trim((string) $reponse);
                    }
                    break;
            }

            if (!array_filter(array_keys($errors), fn ($k) => str_starts_with($k, "$p."))) {
                $out[] = (new QuestionQuiz())
                    ->setEnonce($enonce)
                    ->setType($type)
                    ->setOptions($options)
                    ->setReponseCorrecte((string) $reponse)
                    ->setPoints(number_format($points, 2, '.', ''))
                    ->setOrdre($i + 1);
            }
        }
        return $errors;
    }

    private function normaliserVraiFaux(mixed $v): ?string
    {
        if ($v === true) return 'VRAI';
        if ($v === false) return 'FAUX';
        if (!is_scalar($v)) return null;
        return match ($this->normaliserTexte((string) $v)) {
            'vrai', 'true', '1', 'v', 'oui' => 'VRAI',
            'faux', 'false', '0', 'f', 'non' => 'FAUX',
            default => null,
        };
    }

    private function normaliserTexte(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['à'=>'a','â'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','î'=>'i','ï'=>'i','ô'=>'o','ö'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','œ'=>'oe']);
        return preg_replace('/\s+/u', ' ', $s);
    }

    private function estCorrecte(QuestionQuiz $q, ?string $reponse): bool
    {
        if ($reponse === null) {
            return false;
        }
        return match ($q->getType()) {
            TypeQuestion::QCM => trim($reponse) === $q->getReponseCorrecte(),
            TypeQuestion::VRAI_FAUX => $this->normaliserVraiFaux($reponse) === $q->getReponseCorrecte(),
            TypeQuestion::REPONSE_COURTE => in_array(
                $this->normaliserTexte($reponse),
                array_map(fn ($r) => $this->normaliserTexte($r), explode('|', $q->getReponseCorrecte())),
                true
            ),
        };
    }

    private function terminer(TentativeQuiz $t, array $reponses, \DateTimeInterface $fin): void
    {
        $total = 0.0;
        $obtenu = 0.0;
        foreach ($t->getQuiz()->getQuestions() as $q) {
            $total += (float) $q->getPoints();
            if ($this->estCorrecte($q, $reponses[$q->getId()] ?? null)) {
                $obtenu += (float) $q->getPoints();
            }
        }
        $t->setReponses($reponses)
          ->setDateFin(\DateTime::createFromInterface($fin))
          ->setNoteSur20(number_format($total > 0 ? $obtenu / $total * 20 : 0, 2, '.', ''));
    }

    /** Closes an attempt whose timer ran out. Returns true when it did. */
    private function cloturerSiExpiree(TentativeQuiz $t): bool
    {
        if ($t->getDateFin() === null && new \DateTime() > $this->finAutorisee($t)) {
            $this->terminer($t, $t->getReponses() ?? [], $this->finPrevue($t));
            return true;
        }
        return false;
    }

    /** Timer end, capped by the quiz deadline. */
    private function finPrevue(TentativeQuiz $t): \DateTimeImmutable
    {
        $fin = \DateTimeImmutable::createFromInterface($t->getDateDebut())
            ->modify('+' . $t->getQuiz()->getDureeMinutes() . ' minutes');
        $limite = $t->getQuiz()->getDateLimite();
        if ($limite && $limite < $fin) {
            $fin = \DateTimeImmutable::createFromInterface($limite);
        }
        return $fin;
    }

    private function finAutorisee(TentativeQuiz $t): \DateTimeImmutable
    {
        return $this->finPrevue($t)->modify('+' . self::MARGE_SECONDES . ' seconds');
    }

    private function dateLimitePassee(Quiz $q): bool
    {
        return $q->getDateLimite() !== null && $q->getDateLimite() < new \DateTime();
    }

    private function etudiantVoitQuiz(Etudiant $e, Quiz $q): bool
    {
        $c = $q->getCours();
        return $q->getStatut() === StatutQuiz::PUBLIE
            && $c->isPublie() && !$c->isArchive()
            && $e->getClasse() !== null
            && $c->getClasse()?->getId() === $e->getClasse()->getId();
    }

    private function reponseTentativeEnCours(Quiz $quiz, TentativeQuiz $t): array
    {
        $fin = $this->finPrevue($t);
        return [
            'tentative' => $this->serializeTentative($t) + [
                'finPrevue'          => $fin->format(\DateTimeInterface::ATOM),
                'secondesRestantes'  => max(0, $fin->getTimestamp() - time()),
            ],
            'quiz' => $this->serialize($quiz, false),
        ];
    }

    /** @param bool $avecReponses include the correct answers (teachers, or students after the deadline) */
    private function serialize(Quiz $q, bool $avecReponses, ?TentativeQuiz $tentative = null): array
    {
        $questions = $q->getQuestions()->toArray();
        usort($questions, fn (QuestionQuiz $a, QuestionQuiz $b) => $a->getOrdre() <=> $b->getOrdre());

        $mesReponses = $tentative?->getReponses() ?? [];
        return [
            'id'           => $q->getId(),
            'titre'        => $q->getTitre(),
            'statut'       => $q->getStatut()->value,
            'dureeMinutes' => $q->getDureeMinutes(),
            'dateLimite'   => $q->getDateLimite()?->format('Y-m-d H:i'),
            'cours'        => ['id' => $q->getCours()->getId(), 'intitule' => $q->getCours()->getIntitule()],
            'questions'    => array_map(function (QuestionQuiz $qq) use ($avecReponses, $tentative, $mesReponses) {
                $row = [
                    'id'      => $qq->getId(),
                    'ordre'   => $qq->getOrdre(),
                    'enonce'  => $qq->getEnonce(),
                    'type'    => $qq->getType()->value,
                    'options' => $qq->getType() === TypeQuestion::VRAI_FAUX ? ['VRAI', 'FAUX'] : $qq->getOptions(),
                    'points'  => $qq->getPoints(),
                ];
                if ($avecReponses) {
                    $row['reponseCorrecte'] = $qq->getReponseCorrecte();
                }
                if ($tentative) {
                    $row['maReponse'] = $mesReponses[$qq->getId()] ?? null;
                    $row['correct']   = $this->estCorrecte($qq, $mesReponses[$qq->getId()] ?? null);
                }
                return $row;
            }, $questions),
        ];
    }

    private function serializeTentative(TentativeQuiz $t): array
    {
        return [
            'id'        => $t->getId(),
            'dateDebut' => $t->getDateDebut()->format('Y-m-d H:i:s'),
            'dateFin'   => $t->getDateFin()?->format('Y-m-d H:i:s'),
            'termine'   => $t->getDateFin() !== null,
            'noteSur20' => $t->getNoteSur20(),
        ];
    }
}
