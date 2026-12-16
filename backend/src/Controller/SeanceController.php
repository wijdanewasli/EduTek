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
        ];

        if ($withStudents) {
            $data['etudiants'] = array_values($s->getClasse()->getEtudiants()->map(
                fn (Etudiant $e) => ['id' => $e->getId(), 'nom' => $e->getNom(), 'prenom' => $e->getPrenom()]
            )->toArray());
        }

        return $data;
    }
}