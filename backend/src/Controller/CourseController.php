<?php

namespace App\Controller;

use App\Entity\Cours;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/cours', format: 'json')]
class CourseController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    // ── GET /api/cours ─────────────────────────────────────────────────────────

    #[Route('', name: 'cours_list', methods: ['GET'])]
    public function list(#[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        $qb = $this->em->getRepository(Cours::class)
            ->createQueryBuilder('c')
            ->leftJoin('c.enseignant', 'e')->addSelect('e')
            ->leftJoin('c.matiere', 'm')->addSelect('m')
            ->leftJoin('c.classe', 'cl')->addSelect('cl')
            ->where('c.publie = true');

        // Students only see their class's courses
        if ($user instanceof Etudiant && $user->getClasse()) {
            $qb->andWhere('c.classe = :classe')
               ->setParameter('classe', $user->getClasse());
        }

        // Teachers only see their own courses
        if ($user instanceof Enseignant) {
            $qb->andWhere('c.enseignant = :enseignant')
               ->setParameter('enseignant', $user);
        }

        // Optional filters
        if ($classeId = $request->query->get('classeId')) {
            $qb->andWhere('c.classe = :classeId')->setParameter('classeId', $classeId);
        }
        if ($matiereId = $request->query->get('matiereId')) {
            $qb->andWhere('c.matiere = :matiereId')->setParameter('matiereId', $matiereId);
        }

        $cours = $qb->orderBy('c.dateCreation', 'DESC')->getQuery()->getResult();

        return $this->json([
            'cours' => array_map([$this, 'serializeCoursShort'], $cours),
        ]);
    }

    // ── GET /api/cours/{id} ────────────────────────────────────────────────────

    #[Route('/{id}', name: 'cours_detail', methods: ['GET'])]
    public function detail(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        $cours = $this->em->getRepository(Cours::class)->find($id);

        if (!$cours) {
            return $this->json(['error' => 'Cours introuvable.'], Response::HTTP_NOT_FOUND);
        }

        // Access control: student must be in the right class
        if ($user instanceof Etudiant
            && $user->getClasse()?->getId() !== $cours->getClasse()->getId()) {
            return $this->json(['error' => 'Accès non autorisé.'], Response::HTTP_FORBIDDEN);
        }

        return $this->json(['cours' => $this->serializeCoursDetail($cours)]);
    }

    // ── Serializers ────────────────────────────────────────────────────────────

    private function serializeCoursShort(Cours $c): array
    {
        return [
            'id'           => $c->getId(),
            'intitule'     => $c->getIntitule(),
            'description'  => $c->getDescription(),
            'dateCreation' => $c->getDateCreation()->format('Y-m-d'),
            'publie'       => $c->isPublie(),
            'matiere'      => ['id' => $c->getMatiere()->getId(), 'intitule' => $c->getMatiere()->getIntitule()],
            'classe'       => ['id' => $c->getClasse()->getId(), 'nom' => $c->getClasse()->getNom()],
            'enseignant'   => [
                'id'     => $c->getEnseignant()->getId(),
                'nom'    => $c->getEnseignant()->getNom(),
                'prenom' => $c->getEnseignant()->getPrenom(),
            ],
            'nombreChapitres' => $c->getChapitres()->count(),
        ];
    }

    private function serializeCoursDetail(Cours $c): array
    {
        $data = $this->serializeCoursShort($c);

        $data['chapitres'] = $c->getChapitres()->map(function ($ch) {
            return [
                'id'          => $ch->getId(),
                'titre'       => $ch->getTitre(),
                'description' => $ch->getDescription(),
                'ordre'       => $ch->getOrdre(),
                'ressources'  => $ch->getRessources()->map(function ($r) {
                    return [
                        'id'        => $r->getId(),
                        'titre'     => $r->getTitre(),
                        'type'      => $r->getType()->value,
                        'url'       => $r->getUrl(),
                        'fichier'   => $r->getFichier(),
                        'dateAjout' => $r->getDateAjout()->format('Y-m-d'),
                    ];
                })->toArray(),
            ];
        })->toArray();

        return $data;
    }
}
