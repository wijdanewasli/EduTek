<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\AnneeAcademique;
use App\Entity\Classe;
use App\Entity\Cours;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\Filiere;
use App\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Classes.
 *
 * Everyone:
 *   GET    /api/classes                          admin: all; teacher: classes they teach; student: their own
 *   GET    /api/classes/{id}                     detail (+ student list for admin / its teachers)
 * Admin only:
 *   POST   /api/classes                          create
 *   PATCH  /api/classes/{id}                     edit
 *   DELETE /api/classes/{id}                     delete (only an empty class with no courses)
 *   POST   /api/classes/{id}/etudiants           add students  { "etudiantIds": [4, 5] }
 *   DELETE /api/classes/{id}/etudiants/{etudiantId}   remove a student from the class
 *   GET    /api/filieres, GET /api/annees        choices for the class form
 */
#[Route('/api', format: 'json')]
class ClasseController extends AbstractApiController
{
    #[Route('/classes', name: 'classes_list', methods: ['GET'])]
    public function list(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        $qb = $this->em->createQueryBuilder()
            ->select('cl', 'f', 'a')
            ->from(Classe::class, 'cl')
            ->join('cl.filiere', 'f')
            ->join('cl.anneeAcademique', 'a')
            ->orderBy('cl.niveau', 'ASC')->addOrderBy('cl.code', 'ASC');

        if ($user instanceof Etudiant) {
            if (!$user->getClasse()) {
                return $this->json(['classes' => []]);
            }
            $qb->where('cl = :classe')->setParameter('classe', $user->getClasse());
        } elseif ($user instanceof Enseignant) {
            $qb->where('EXISTS (SELECT c.id FROM ' . Cours::class . ' c WHERE c.classe = cl AND c.enseignant = :me)')
               ->setParameter('me', $user);
        } elseif (!$user instanceof Administrateur) {
            return $this->forbidden();
        }

        $classes = $qb->getQuery()->getResult();

        // Head counts in one query
        $effectifs = [];
        if ($classes) {
            $rows = $this->em->createQuery(
                'SELECT IDENTITY(e.classe) AS classeId, COUNT(e.id) AS nb FROM ' . Etudiant::class . ' e
                 WHERE e.classe IN (:classes) GROUP BY e.classe'
            )->setParameter('classes', $classes)->getArrayResult();
            foreach ($rows as $r) {
                $effectifs[(int) $r['classeId']] = (int) $r['nb'];
            }
        }

        return $this->json([
            'classes' => array_map(fn (Classe $c) => $this->serialize($c, $effectifs[$c->getId()] ?? 0), $classes),
        ]);
    }

    #[Route('/classes/{id}', name: 'classes_detail', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function detail(int $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $classe = $this->em->find(Classe::class, $id);
        if (!$classe) {
            return $this->notFound('Classe introuvable.');
        }

        $estAdmin = $user instanceof Administrateur;
        $enseigneIci = $user instanceof Enseignant
            && $this->em->getRepository(Cours::class)->findOneBy(['classe' => $classe, 'enseignant' => $user]) !== null;
        $estMembre = $user instanceof Etudiant && $user->getClasse()?->getId() === $classe->getId();

        if (!$estAdmin && !$enseigneIci && !$estMembre) {
            return $this->notFound('Classe introuvable.');
        }

        $data = $this->serialize($classe, $this->effectif($classe));

        $data['cours'] = array_map(fn (Cours $c) => [
            'id'         => $c->getId(),
            'intitule'   => $c->getIntitule(),
            'matiere'    => ['id' => $c->getMatiere()->getId(), 'intitule' => $c->getMatiere()->getIntitule()],
            'enseignant' => ['id' => $c->getEnseignant()->getId(), 'nom' => $c->getEnseignant()->getNom(), 'prenom' => $c->getEnseignant()->getPrenom()],
        ], $this->em->getRepository(Cours::class)->findBy(['classe' => $classe]));

        // Student list: admin and teachers only (students don't get classmates' contact details)
        if ($estAdmin || $enseigneIci) {
            $data['etudiants'] = array_map(fn (Etudiant $e) => $this->serializeEtudiant($e),
                $this->em->getRepository(Etudiant::class)->findBy(['classe' => $classe], ['nom' => 'ASC', 'prenom' => 'ASC']));
        }

        return $this->json(['classe' => $data]);
    }

    /** Body: { "code": "GL2-A", "nom": "Génie Logiciel 2 A", "niveau": 2, "filiereId": 1, "anneeAcademiqueId": 1 } */
    #[Route('/classes', name: 'classes_create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden('Seuls les administrateurs gèrent les classes.');
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }

        $classe = new Classe();
        $errors = $this->appliquer($classe, $data, true);
        if ($errors) {
            return $this->validation($errors);
        }
        $this->em->persist($classe);
        $this->em->flush();

        return $this->json(['classe' => $this->serialize($classe, 0)], Response::HTTP_CREATED);
    }

    #[Route('/classes/{id}', name: 'classes_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(int $id, Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden('Seuls les administrateurs gèrent les classes.');
        }
        $classe = $this->em->find(Classe::class, $id);
        if (!$classe) {
            return $this->notFound('Classe introuvable.');
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }
        $errors = $this->appliquer($classe, $data, false);
        if ($errors) {
            $this->em->refresh($classe);
            return $this->validation($errors);
        }
        $this->em->flush();

        return $this->json(['classe' => $this->serialize($classe, $this->effectif($classe))]);
    }

    #[Route('/classes/{id}', name: 'classes_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden('Seuls les administrateurs gèrent les classes.');
        }
        $classe = $this->em->find(Classe::class, $id);
        if (!$classe) {
            return $this->notFound('Classe introuvable.');
        }
        if ($this->effectif($classe) > 0) {
            return $this->error('Retirez d\'abord les étudiants de cette classe.', Response::HTTP_CONFLICT);
        }
        if ($this->em->getRepository(Cours::class)->count(['classe' => $classe]) > 0) {
            return $this->error('Des cours sont rattachés à cette classe : supprimez-les ou déplacez-les d\'abord.', Response::HTTP_CONFLICT);
        }
        try {
            $this->em->remove($classe);
            $this->em->flush();
        } catch (\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException) {
            return $this->error('Cette classe est encore utilisée (séances, annonces…) : elle ne peut pas être supprimée.', Response::HTTP_CONFLICT);
        }

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    /** Body: { "etudiantIds": [4, 5, 6] } — a student already in another class is moved here. */
    #[Route('/classes/{id}/etudiants', name: 'classes_add_etudiants', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function ajouterEtudiants(int $id, Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden('Seuls les administrateurs gèrent les classes.');
        }
        $classe = $this->em->find(Classe::class, $id);
        if (!$classe) {
            return $this->notFound('Classe introuvable.');
        }
        $data = $this->body($request);
        if ($data === null) {
            return $this->invalidJson();
        }
        $ids = $data['etudiantIds'] ?? null;
        if (!is_array($ids) || $ids === []) {
            return $this->validation(['etudiantIds' => 'Envoyez une liste d\'identifiants d\'étudiants.']);
        }
        $ids = array_values(array_unique(array_filter(array_map(fn ($v) => $this->parseInt($v), $ids), fn ($v) => $v !== null)));

        $etudiants = $this->em->getRepository(Etudiant::class)->findBy(['id' => $ids]);
        $trouves = array_map(fn (Etudiant $e) => $e->getId(), $etudiants);
        $manquants = array_values(array_diff($ids, $trouves));
        if ($manquants) {
            return $this->validation(['etudiantIds' => 'Étudiants introuvables : ' . implode(', ', $manquants)]);
        }

        $deplaces = [];
        foreach ($etudiants as $e) {
            $ancienne = $e->getClasse();
            if ($ancienne && $ancienne->getId() !== $classe->getId()) {
                $deplaces[] = ['etudiantId' => $e->getId(), 'ancienneClasse' => $ancienne->getCode()];
            }
            $e->setClasse($classe);
        }
        $this->em->flush();

        return $this->json([
            'classe'   => $this->serialize($classe, $this->effectif($classe)),
            'ajoutes'  => count($etudiants),
            'deplaces' => $deplaces,
        ]);
    }

    #[Route('/classes/{id}/etudiants/{etudiantId}', name: 'classes_remove_etudiant', methods: ['DELETE'], requirements: ['id' => '\d+', 'etudiantId' => '\d+'])]
    public function retirerEtudiant(int $id, int $etudiantId, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden('Seuls les administrateurs gèrent les classes.');
        }
        $classe = $this->em->find(Classe::class, $id);
        $etudiant = $this->em->find(Etudiant::class, $etudiantId);
        if (!$classe || !$etudiant || $etudiant->getClasse()?->getId() !== $classe->getId()) {
            return $this->notFound('Cet étudiant n\'est pas dans cette classe.');
        }
        // Only the owning side (Etudiant::$classe) is changed: loading Classe::$etudiants here
        // would make Doctrine put the old class back on the student.
        $etudiant->setClasse(null);
        $this->em->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/filieres', name: 'filieres_list', methods: ['GET'])]
    public function filieres(): JsonResponse
    {
        return $this->json(['filieres' => array_map(fn (Filiere $f) => [
            'id' => $f->getId(), 'code' => $f->getCode(), 'intitule' => $f->getIntitule(),
        ], $this->em->getRepository(Filiere::class)->findBy([], ['intitule' => 'ASC']))]);
    }

    #[Route('/annees', name: 'annees_list', methods: ['GET'])]
    public function annees(): JsonResponse
    {
        return $this->json(['annees' => array_map(fn (AnneeAcademique $a) => [
            'id' => $a->getId(), 'libelle' => $a->getLibelle(), 'courante' => $a->isCourante(),
            'dateDebut' => $a->getDateDebut()->format('Y-m-d'), 'dateFin' => $a->getDateFin()->format('Y-m-d'),
        ], $this->em->getRepository(AnneeAcademique::class)->findBy([], ['dateDebut' => 'DESC']))]);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function appliquer(Classe $classe, array $data, bool $creation): array
    {
        $errors = [];

        if ($creation || array_key_exists('code', $data)) {
            $code = is_string($data['code'] ?? null) ? strtoupper(trim($data['code'])) : '';
            if ($code === '' || mb_strlen($code) > 20) {
                $errors['code'] = 'Le code est obligatoire (20 caractères max).';
            } else {
                $doublon = $this->em->getRepository(Classe::class)->findOneBy(['code' => $code]);
                if ($doublon && $doublon->getId() !== $classe->getId()) {
                    $errors['code'] = 'Ce code est déjà utilisé par une autre classe.';
                } else {
                    $classe->setCode($code);
                }
            }
        }
        if ($creation || array_key_exists('nom', $data)) {
            $nom = is_string($data['nom'] ?? null) ? trim($data['nom']) : '';
            if ($nom === '' || mb_strlen($nom) > 100) {
                $errors['nom'] = 'Le nom est obligatoire (100 caractères max).';
            } else {
                $classe->setNom($nom);
            }
        }
        if ($creation || array_key_exists('niveau', $data)) {
            $niveau = array_key_exists('niveau', $data) ? $this->parseInt($data['niveau']) : 1;
            if ($niveau === null || $niveau < 1 || $niveau > 8) {
                $errors['niveau'] = 'Le niveau doit être compris entre 1 et 8.';
            } else {
                $classe->setNiveau($niveau);
            }
        }
        if ($creation || array_key_exists('filiereId', $data)) {
            $fid = $this->parseInt($data['filiereId'] ?? null);
            $filiere = $fid !== null ? $this->em->find(Filiere::class, $fid) : null;
            if (!$filiere) {
                $errors['filiereId'] = 'Filière introuvable.';
            } else {
                $classe->setFiliere($filiere);
            }
        }
        if ($creation || array_key_exists('anneeAcademiqueId', $data)) {
            if (array_key_exists('anneeAcademiqueId', $data)) {
                $aid = $this->parseInt($data['anneeAcademiqueId']);
                $annee = $aid !== null ? $this->em->find(AnneeAcademique::class, $aid) : null;
            } else {
                $annee = $this->em->getRepository(AnneeAcademique::class)->findOneBy(['courante' => true]);
            }
            if (!$annee) {
                $errors['anneeAcademiqueId'] = 'Année académique introuvable.';
            } else {
                $classe->setAnneeAcademique($annee);
            }
        }

        return $errors;
    }

    private function effectif(Classe $c): int
    {
        return $this->em->getRepository(Etudiant::class)->count(['classe' => $c]);
    }

    private function serialize(Classe $c, int $effectif): array
    {
        return [
            'id'       => $c->getId(),
            'code'     => $c->getCode(),
            'nom'      => $c->getNom(),
            'niveau'   => $c->getNiveau(),
            'effectif' => $effectif,
            'filiere'  => ['id' => $c->getFiliere()->getId(), 'code' => $c->getFiliere()->getCode(), 'intitule' => $c->getFiliere()->getIntitule()],
            'anneeAcademique' => ['id' => $c->getAnneeAcademique()->getId(), 'libelle' => $c->getAnneeAcademique()->getLibelle()],
        ];
    }

    private function serializeEtudiant(Etudiant $e): array
    {
        return [
            'id'                => $e->getId(),
            'nom'               => $e->getNom(),
            'prenom'            => $e->getPrenom(),
            'email'             => $e->getEmail(),
            'numeroInscription' => $e->getNumeroInscription(),
        ];
    }
}
