<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\Seance;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/seances', format: 'json')]
class SeanceController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    #[Route('', name: 'seances_list', methods: ['GET'])]
    public function list(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        $repo = $this->em->getRepository(Seance::class);

        if ($user instanceof Etudiant) {
            $seances = $user->getClasse() ? $repo->findBy(['classe' => $user->getClasse()]) : [];
        } elseif ($user instanceof Enseignant) {
            $seances = $repo->findBy(['enseignant' => $user]);
        } elseif ($user instanceof Administrateur) {
            $seances = $repo->findAll();
        } else {
            return $this->json(['error' => 'Acces non autorise.'], Response::HTTP_FORBIDDEN);
        }

        // La liste des etudiants n'est pas envoyee aux etudiants
        $withStudents = !$user instanceof Etudiant;

        return $this->json([
            'seances' => array_map(fn (Seance $s) => $this->serialize($s, $withStudents), $seances),
        ]);
    }

    #[Route('/options', name: 'seances_options', methods: ['GET'])]
    public function options(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->json(['error' => 'Réservé aux administrateurs.'], Response::HTTP_FORBIDDEN);
        }

        return $this->json([
            'classes'     => array_map(fn ($c) => ['id' => $c->getId(), 'nom' => $c->getNom()], $this->em->getRepository(\App\Entity\Classe::class)->findBy([], ['nom' => 'ASC'])),
            'matieres'    => array_map(fn ($m) => ['id' => $m->getId(), 'intitule' => $m->getIntitule()], $this->em->getRepository(\App\Entity\Matiere::class)->findBy([], ['intitule' => 'ASC'])),
            'enseignants' => array_map(fn ($e) => ['id' => $e->getId(), 'nom' => $e->getNom(), 'prenom' => $e->getPrenom()], $this->em->getRepository(Enseignant::class)->findBy([], ['nom' => 'ASC'])),
        ]);
    }

    #[Route('', name: 'seances_create', methods: ['POST'])]
    public function create(#[CurrentUser] Utilisateur $user, \Symfony\Component\HttpFoundation\Request $request): JsonResponse
    {
        return $this->save($user, $request, new Seance(), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'seances_update', methods: ['PATCH'])]
    public function update(#[CurrentUser] Utilisateur $user, string $id, \Symfony\Component\HttpFoundation\Request $request): JsonResponse
    {
        $seance = $this->em->getRepository(Seance::class)->find($id);

        return $seance ? $this->save($user, $request, $seance, Response::HTTP_OK)
            : $this->json(['error' => 'Séance introuvable.'], Response::HTTP_NOT_FOUND);
    }

    #[Route('/{id}', name: 'seances_delete', methods: ['DELETE'])]
    public function delete(#[CurrentUser] Utilisateur $user, string $id): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->json(['error' => 'Réservé aux administrateurs.'], Response::HTTP_FORBIDDEN);
        }
        $seance = $this->em->getRepository(Seance::class)->find($id);
        if (!$seance) {
            return $this->json(['error' => 'Séance introuvable.'], Response::HTTP_NOT_FOUND);
        }
        $this->em->remove($seance);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function save(Utilisateur $user, \Symfony\Component\HttpFoundation\Request $request, Seance $seance, int $status): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->json(['error' => 'Réservé aux administrateurs.'], Response::HTTP_FORBIDDEN);
        }
        $d = json_decode($request->getContent(), true);
        if (!is_array($d)) {
            return $this->json(['error' => 'Corps JSON invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $classe = $this->em->getRepository(\App\Entity\Classe::class)->find($d['classeId'] ?? 0);
        $matiere = $this->em->getRepository(\App\Entity\Matiere::class)->find($d['matiereId'] ?? 0);
        $prof = $this->em->getRepository(Enseignant::class)->find($d['enseignantId'] ?? 0);
        $jour = is_string($d['jour'] ?? null) ? \App\Enum\JourSemaine::tryFrom(strtoupper($d['jour'])) : null;
        $debut = \DateTime::createFromFormat('!H:i', (string) ($d['heureDebut'] ?? ''));
        $fin = \DateTime::createFromFormat('!H:i', (string) ($d['heureFin'] ?? ''));

        $errors = [];
        foreach (['classeId' => $classe, 'matiereId' => $matiere, 'enseignantId' => $prof, 'jour' => $jour, 'heureDebut' => $debut, 'heureFin' => $fin] as $field => $value) {
            if (!$value) {
                $errors[$field] = 'Valeur invalide ou manquante.';
            }
        }
        if (!$errors && $fin <= $debut) {
            $errors['heureFin'] = "L'heure de fin doit suivre l'heure de début.";
        }
        if ($errors) {
            return $this->json(['error' => 'Données invalides.', 'details' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        foreach ($this->em->getRepository(Seance::class)->findBy(['jour' => $jour]) as $autre) {
            if ($autre->getId() === $seance->getId() || $autre->getHeureDebut() >= $fin || $autre->getHeureFin() <= $debut) {
                continue;
            }
            if ($autre->getClasse()->getId() === $classe->getId() || $autre->getEnseignant()->getId() === $prof->getId()) {
                return $this->json(['error' => 'Conflit : la classe ou l\'enseignant a déjà une séance sur ce créneau.'], Response::HTTP_CONFLICT);
            }
        }

        $salle = is_string($d['salle'] ?? null) ? trim($d['salle']) : '';
        $seance->setClasse($classe)->setMatiere($matiere)->setEnseignant($prof)->setJour($jour)
            ->setHeureDebut($debut)->setHeureFin($fin)->setSalle($salle !== '' ? mb_substr($salle, 0, 50) : null);
        $this->em->persist($seance);
        $this->em->flush();

        return $this->json(['seance' => $this->serialize($seance, true)], $status);
    }

    private function serialize(Seance $s, bool $withStudents): array
    {
        $data = [
            'id'         => $s->getId(),
            'jour'       => $s->getJour()->value,
            'heureDebut' => $s->getHeureDebut()->format('H:i'),
            'heureFin'   => $s->getHeureFin()->format('H:i'),
            'matiere'    => $s->getMatiere()->getIntitule(),
            'classe'     => $s->getClasse()->getNom(),
            'salle'      => $s->getSalle(),
            'classeId'     => $s->getClasse()->getId(),
            'matiereId'    => $s->getMatiere()->getId(),
            'enseignantId' => $s->getEnseignant()->getId(),
        ];

        if ($withStudents) {
            $data['etudiants'] = array_values($s->getClasse()->getEtudiants()->map(
                fn (Etudiant $e) => ['id' => $e->getId(), 'nom' => $e->getNom(), 'prenom' => $e->getPrenom()]
            )->toArray());
        }

        return $data;
    }
}