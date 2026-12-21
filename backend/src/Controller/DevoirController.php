<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\Cours;
use App\Entity\Devoir;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\SoumissionDevoir;
use App\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Creating devoirs, submitting them and grading them.
 *
 * Teacher / admin:
 *   POST   /api/devoirs                      create
 *   GET    /api/devoirs/{id}                 detail
 *   PATCH  /api/devoirs/{id}                 edit
 *   POST   /api/devoirs/{id}/publier         publish
 *   DELETE /api/devoirs/{id}                 delete (only when nothing was submitted)
 *   GET    /api/devoirs/{id}/soumissions     every student of the class, with their submission or null
 *   PATCH  /api/soumissions/{id}/note        grade a submission
 * Student:
 *   POST   /api/devoirs/{id}/soumissions     submit (multipart, field "fichier"); resubmitting replaces the file
 * Both:
 *   GET    /api/soumissions/{id}/fichier     download the submitted file (owner student or the course's teacher)
 */
#[Route('/api', format: 'json')]
class DevoirController extends AbstractApiController
{
    private const EXTENSIONS = ['pdf', 'doc', 'docx', 'odt', 'txt', 'zip', 'rar', '7z', 'png', 'jpg', 'jpeg', 'ppt', 'pptx', 'xls', 'xlsx', 'py', 'java', 'c', 'cpp', 'js', 'ts', 'php', 'sql'];
    private const TYPES_MIME = [
        'pdf' => 'application/pdf', 'txt' => 'text/plain', 'zip' => 'application/zip',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'odt' => 'application/vnd.oasis.opendocument.text',
    ];
    private const TAILLE_MAX = 10 * 1024 * 1024; // 10 Mo

    // ── Teacher side ───────────────────────────────────────────────────────────

    /**
     * Body: { "coursId": 1, "titre": "...", "consigne": "...", "dateLimite": "2027-01-15T23:59",
     *         "bareme": 20, "publie": false }
     */
    #[Route('/devoirs', name: 'devoirs_create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Enseignant && !$user instanceof Administrateur) {
            return $this->forbidden('Seuls les enseignants peuvent créer un devoir.');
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
            return $this->forbidden("Ce cours ne vous appartient pas.");
        }

        $devoir = (new Devoir())->setCours($cours);
        $errors = $this->appliquer($devoir, $data, true);
        if ($errors) {
            return $this->validation($errors);
        }
        if (($data['publie'] ?? false) === true) {
            $devoir->publier();
        }

        $this->em->persist($devoir);
        $this->em->flush();

        return $this->json(['devoir' => $this->serialize($devoir)], Response::HTTP_CREATED);
    }

    #[Route('/devoirs/{id}', name: 'devoirs_detail', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function detail(int $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $devoir = $this->em->find(Devoir::class, $id);
        if (!$devoir) {
            return $this->notFound('Devoir introuvable.');
        }
        if ($user instanceof Etudiant) {
            if (!$this->etudiantVoitDevoir($user, $devoir)) {
                return $this->notFound('Devoir introuvable.');
            }
            $s = $this->em->getRepository(SoumissionDevoir::class)->findOneBy(['devoir' => $devoir, 'etudiant' => $user]);
            return $this->json(['devoir' => $this->serialize($devoir) + ['soumission' => $s ? $this->serializeSoumission($s) : null]]);
        }
        if (!$this->peutGererCours($user, $devoir->getCours())) {
            return $this->forbidden();
        }
        return $this->json(['devoir' => $this->serialize($devoir) + ['nombreSoumissions' => $devoir->getSoumissions()->count()]]);
    }

    /** Body: any of titre, consigne, dateLimite, bareme, publie (true only) */
    #[Route('/devoirs/{id}', name: 'devoirs_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(int $id, Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $devoir = $this->em->find(Devoir::class, $id);
        if (!$devoir) {
            return $this->notFound('Devoir introuvable.');
        }
        if (!$this->peutGererCours($user, $devoir->getCours())) {
            return $this->forbidden();
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }

        // The scale can't change once some submissions are graded
        if (array_key_exists('bareme', $data)) {
            $dejaNotees = (int) $this->em->createQuery(
                'SELECT COUNT(s.id) FROM ' . SoumissionDevoir::class . ' s WHERE s.devoir = :d AND s.note IS NOT NULL'
            )->setParameter('d', $devoir)->getSingleScalarResult();
            if ($dejaNotees > 0 && $this->parseNumber($data['bareme']) !== $devoir->getBareme()) {
                return $this->error('Impossible de changer le barème : des copies sont déjà notées.', Response::HTTP_CONFLICT);
            }
        }
        if (array_key_exists('publie', $data) && $data['publie'] === false && $devoir->isPublie()) {
            return $this->error('Un devoir publié ne peut pas être dépublié.', Response::HTTP_CONFLICT);
        }

        $errors = $this->appliquer($devoir, $data, false);
        if ($errors) {
            $this->em->refresh($devoir);
            return $this->validation($errors);
        }
        if (($data['publie'] ?? false) === true) {
            $devoir->publier();
        }
        $this->em->flush();

        return $this->json(['devoir' => $this->serialize($devoir)]);
    }

    #[Route('/devoirs/{id}/publier', name: 'devoirs_publier', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function publier(int $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $devoir = $this->em->find(Devoir::class, $id);
        if (!$devoir) {
            return $this->notFound('Devoir introuvable.');
        }
        if (!$this->peutGererCours($user, $devoir->getCours())) {
            return $this->forbidden();
        }
        $devoir->publier();
        $this->em->flush();

        return $this->json(['devoir' => $this->serialize($devoir)]);
    }

    #[Route('/devoirs/{id}', name: 'devoirs_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $devoir = $this->em->find(Devoir::class, $id);
        if (!$devoir) {
            return $this->notFound('Devoir introuvable.');
        }
        if (!$this->peutGererCours($user, $devoir->getCours())) {
            return $this->forbidden();
        }
        if ($devoir->getSoumissions()->count() > 0) {
            return $this->error('Des étudiants ont déjà rendu ce devoir : il ne peut plus être supprimé.', Response::HTTP_CONFLICT);
        }
        $this->em->remove($devoir);
        $this->em->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/devoirs/{id}/soumissions', name: 'devoirs_soumissions', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function soumissions(int $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $devoir = $this->em->find(Devoir::class, $id);
        if (!$devoir) {
            return $this->notFound('Devoir introuvable.');
        }
        if (!$this->peutGererCours($user, $devoir->getCours())) {
            return $this->forbidden();
        }

        $parEtudiant = [];
        foreach ($devoir->getSoumissions() as $s) {
            $parEtudiant[$s->getEtudiant()->getId()] = $s;
        }

        $lignes = [];
        $etudiants = $this->em->getRepository(Etudiant::class)->findBy(['classe' => $devoir->getCours()->getClasse()], ['nom' => 'ASC', 'prenom' => 'ASC']);
        foreach ($etudiants as $e) {
            $s = $parEtudiant[$e->getId()] ?? null;
            unset($parEtudiant[$e->getId()]);
            $lignes[] = $this->ligneEtudiant($e, $s);
        }
        // Students who submitted and have since left the class
        foreach ($parEtudiant as $s) {
            $lignes[] = $this->ligneEtudiant($s->getEtudiant(), $s);
        }

        $rendus = count(array_filter($lignes, fn ($l) => $l['soumission'] !== null));

        return $this->json([
            'devoir'      => $this->serialize($devoir),
            'statistiques' => [
                'effectif' => count($etudiants),
                'rendus'   => $rendus,
                'notes'    => count(array_filter($lignes, fn ($l) => ($l['soumission']['note'] ?? null) !== null)),
                'enRetard' => count(array_filter($lignes, fn ($l) => $l['soumission']['enRetard'] ?? false)),
            ],
            'etudiants'   => $lignes,
        ]);
    }

    /** Body: { "note": 15.5, "commentaire": "Bon travail" } */
    #[Route('/soumissions/{id}/note', name: 'soumissions_noter', methods: ['PATCH', 'POST'], requirements: ['id' => '\d+'])]
    public function noter(int $id, Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $s = $this->em->find(SoumissionDevoir::class, $id);
        if (!$s) {
            return $this->notFound('Soumission introuvable.');
        }
        if (!$this->peutGererCours($user, $s->getDevoir()->getCours())) {
            return $this->forbidden();
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }

        $note = $this->parseNumber($data['note'] ?? null);
        if ($note === null) {
            return $this->validation(['note' => 'La note est obligatoire.']);
        }
        $commentaire = $data['commentaire'] ?? null;
        if ($commentaire !== null && !is_string($commentaire)) {
            return $this->validation(['commentaire' => 'Le commentaire doit être un texte.']);
        }
        try {
            $s->noter($note, $commentaire !== null ? trim($commentaire) : null);
        } catch (\InvalidArgumentException $e) {
            return $this->validation(['note' => $e->getMessage()]);
        }
        $this->em->flush();

        return $this->json(['soumission' => $this->serializeSoumission($s)]);
    }

    // ── Student side ───────────────────────────────────────────────────────────

    /** multipart/form-data with a "fichier" file field */
    #[Route('/devoirs/{id}/soumissions', name: 'devoirs_soumettre', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function soumettre(int $id, Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Etudiant) {
            return $this->forbidden('Seuls les étudiants peuvent rendre un devoir.');
        }
        $devoir = $this->em->find(Devoir::class, $id);
        if (!$devoir || !$this->etudiantVoitDevoir($user, $devoir)) {
            return $this->notFound('Devoir introuvable.');
        }

        $existante = $this->em->getRepository(SoumissionDevoir::class)->findOneBy(['devoir' => $devoir, 'etudiant' => $user]);
        if ($existante) {
            if ($existante->getNote() !== null) {
                return $this->error('Ce devoir est déjà noté : il ne peut plus être modifié.', Response::HTTP_CONFLICT);
            }
            if (!$devoir->estOuvert()) {
                return $this->error('La date limite est passée : votre rendu ne peut plus être remplacé.', Response::HTTP_CONFLICT);
            }
        }

        $fichier = $request->files->get('fichier');
        if (!$fichier instanceof UploadedFile) {
            return $this->validation(['fichier' => 'Ajoutez un fichier (champ "fichier", envoi multipart/form-data).']);
        }
        if (!$fichier->isValid()) {
            return $this->validation(['fichier' => "L'envoi du fichier a échoué : " . $fichier->getErrorMessage()]);
        }
        if ($fichier->getSize() > self::TAILLE_MAX) {
            return $this->validation(['fichier' => 'Le fichier dépasse 10 Mo.']);
        }
        $ext = strtolower($fichier->getClientOriginalExtension());
        if (!in_array($ext, self::EXTENSIONS, true)) {
            return $this->validation(['fichier' => 'Type de fichier non accepté (' . implode(', ', self::EXTENSIONS) . ').']);
        }

        // Stored outside public/ so only the student and the teacher can download it
        $relatif = sprintf('devoirs/%d/%d_%s.%s', $devoir->getId(), $user->getId(), bin2hex(random_bytes(8)), $ext);
        $absolu = $this->dossierUploads() . '/' . $relatif;
        try {
            $fichier->move(dirname($absolu), basename($absolu));
        } catch (\Throwable) {
            return $this->error("Impossible d'enregistrer le fichier.", Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $ancien = $existante?->getFichier();
        $s = $existante ?? (new SoumissionDevoir())->setDevoir($devoir)->setEtudiant($user);
        $s->deposer($relatif);
        if (!$existante) {
            $this->em->persist($s);
        }
        $this->em->flush();

        if ($ancien && $ancien !== $relatif) {
            @unlink($this->dossierUploads() . '/' . $ancien);
        }

        return $this->json(['soumission' => $this->serializeSoumission($s)], $existante ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    #[Route('/soumissions/{id}/fichier', name: 'soumissions_fichier', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function fichier(int $id, #[CurrentUser] Utilisateur $user): Response
    {
        $s = $this->em->find(SoumissionDevoir::class, $id);
        if (!$s) {
            return $this->notFound('Soumission introuvable.');
        }
        $estProprietaire = $user instanceof Etudiant && $s->getEtudiant()->getId() === $user->getId();
        if (!$estProprietaire && !$this->peutGererCours($user, $s->getDevoir()->getCours())) {
            return $this->forbidden();
        }
        $chemin = $this->dossierUploads() . '/' . $s->getFichier();
        if (!$s->getFichier() || str_contains($s->getFichier(), '..') || !is_file($chemin)) {
            return $this->notFound('Fichier introuvable.');
        }
        $e = $s->getEtudiant();
        $nom = sprintf('%s_%s_devoir%d.%s', $e->getNom(), $e->getPrenom(), $s->getDevoir()->getId(), pathinfo($chemin, PATHINFO_EXTENSION));

        $response = new BinaryFileResponse($chemin);
        // Set explicitly: guessing it would need symfony/mime, which the project doesn't have
        $response->headers->set('Content-Type', self::TYPES_MIME[strtolower(pathinfo($chemin, PATHINFO_EXTENSION))] ?? 'application/octet-stream');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nom, 'devoir.' . pathinfo($chemin, PATHINFO_EXTENSION));
        return $response;
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    /** Applies titre/consigne/dateLimite/bareme from $data. Returns validation errors. */
    private function appliquer(Devoir $devoir, array $data, bool $creation): array
    {
        $errors = [];

        if ($creation || array_key_exists('titre', $data)) {
            $titre = is_string($data['titre'] ?? null) ? trim($data['titre']) : '';
            if ($titre === '' || mb_strlen($titre) > 200) {
                $errors['titre'] = 'Le titre est obligatoire (200 caractères max).';
            } else {
                $devoir->setTitre($titre);
            }
        }
        if ($creation || array_key_exists('consigne', $data)) {
            $consigne = is_string($data['consigne'] ?? null) ? trim($data['consigne']) : '';
            if ($consigne === '') {
                $errors['consigne'] = 'La consigne est obligatoire.';
            } else {
                $devoir->setConsigne($consigne);
            }
        }
        if ($creation || array_key_exists('dateLimite', $data)) {
            $date = $this->parseDate($data['dateLimite'] ?? null);
            if (!$date) {
                $errors['dateLimite'] = 'Date limite invalide (format attendu : 2027-01-15T23:59).';
            } elseif ($date <= new \DateTimeImmutable()) {
                $errors['dateLimite'] = 'La date limite doit être dans le futur.';
            } else {
                $devoir->setDateLimite($date);
            }
        }
        if ($creation || array_key_exists('bareme', $data)) {
            $bareme = array_key_exists('bareme', $data) ? $this->parseNumber($data['bareme']) : 20.0;
            if ($bareme === null || $bareme <= 0 || $bareme > 100) {
                $errors['bareme'] = 'Le barème doit être compris entre 1 et 100.';
            } else {
                $devoir->setBareme($bareme);
            }
        }
        if (array_key_exists('publie', $data) && !is_bool($data['publie'])) {
            $errors['publie'] = 'publie doit valoir true ou false.';
        }

        return $errors;
    }

    /** Published devoir of a published, non-archived course of the student's own class. */
    private function etudiantVoitDevoir(Etudiant $e, Devoir $d): bool
    {
        $c = $d->getCours();
        return $d->isPublie()
            && $c->isPublie() && !$c->isArchive()
            && $e->getClasse() !== null
            && $c->getClasse()?->getId() === $e->getClasse()->getId();
    }

    private function dossierUploads(): string
    {
        return $this->getParameter('kernel.project_dir') . '/var/uploads';
    }

    private function ligneEtudiant(Etudiant $e, ?SoumissionDevoir $s): array
    {
        return [
            'etudiant'   => ['id' => $e->getId(), 'nom' => $e->getNom(), 'prenom' => $e->getPrenom()],
            'soumission' => $s ? $this->serializeSoumission($s) : null,
        ];
    }

    private function serialize(Devoir $d): array
    {
        return [
            'id'          => $d->getId(),
            'titre'       => $d->getTitre(),
            'consigne'    => $d->getConsigne(),
            'bareme'      => $d->getBareme(),
            'dateCreation' => $d->getDateCreation()->format('Y-m-d H:i'),
            'dateLimite'  => $d->getDateLimite()?->format('Y-m-d H:i'),
            'publie'      => $d->isPublie(),
            'ouvert'      => $d->estOuvert(),
            'cours'       => ['id' => $d->getCours()->getId(), 'intitule' => $d->getCours()->getIntitule()],
        ];
    }

    private function serializeSoumission(SoumissionDevoir $s): array
    {
        return [
            'id'          => $s->getId(),
            'nomFichier'  => basename((string) $s->getFichier()),
            'urlFichier'  => '/api/soumissions/' . $s->getId() . '/fichier',
            'dateDepot'   => $s->getDateDepot()->format('Y-m-d H:i'),
            'enRetard'    => $s->isEnRetard(),
            'estRetard'   => $s->isEnRetard(), // old key, kept for the frontend
            'note'        => $s->getNote(),
            'commentaire' => $s->getCommentaireEnseignant(),
        ];
    }
}
