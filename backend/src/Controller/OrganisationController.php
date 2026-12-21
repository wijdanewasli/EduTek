<?php

namespace App\Controller;

use App\Entity\Administrateur;
use App\Entity\AnneeAcademique;
use App\Entity\Classe;
use App\Entity\Cours;
use App\Entity\Enseignant;
use App\Entity\Filiere;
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

#[Route('/api/organisation', format: 'json')]
class OrganisationController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    #[Route('', name: 'organisation_list', methods: ['GET'])]
    public function list(#[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }

        return $this->json([
            'filieres' => array_map(
                fn (Filiere $filiere) => $this->serializeFiliere($filiere),
                $this->em->getRepository(Filiere::class)->findBy([], ['intitule' => 'ASC']),
            ),
            'matieres' => array_map(
                fn (Matiere $matiere) => $this->serializeMatiere($matiere),
                $this->em->getRepository(Matiere::class)->findBy([], ['intitule' => 'ASC']),
            ),
            'annees' => array_map(
                fn (AnneeAcademique $annee) => $this->serializeAnnee($annee),
                $this->em->getRepository(AnneeAcademique::class)->findBy([], ['dateDebut' => 'DESC']),
            ),
        ]);
    }

    #[Route('/filieres', name: 'organisation_filiere_create', methods: ['POST'])]
    public function createFiliere(#[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }
        $data = $this->decode($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $values = $this->filiereValues($data);
        if ($values instanceof JsonResponse) {
            return $values;
        }
        if ($this->em->getRepository(Filiere::class)->findOneBy(['code' => $values['code']])) {
            return $this->json(['error' => 'Ce code de filière existe déjà.'], Response::HTTP_CONFLICT);
        }

        $filiere = (new Filiere())
            ->setCode($values['code'])
            ->setIntitule($values['intitule'])
            ->setDescription($values['description']);
        $this->em->persist($filiere);
        $this->em->flush();

        return $this->json(['filiere' => $this->serializeFiliere($filiere)], Response::HTTP_CREATED);
    }

    #[Route('/filieres/{id}', name: 'organisation_filiere_update', methods: ['PATCH'])]
    public function updateFiliere(string $id, #[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }
        $filiere = $this->em->getRepository(Filiere::class)->find($id);
        if (!$filiere) {
            return $this->notFound('Filière introuvable.');
        }
        $data = $this->decode($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $values = $this->filiereValues($data);
        if ($values instanceof JsonResponse) {
            return $values;
        }
        $duplicate = $this->em->getRepository(Filiere::class)->findOneBy(['code' => $values['code']]);
        if ($duplicate && $duplicate->getId() !== $filiere->getId()) {
            return $this->json(['error' => 'Ce code de filière existe déjà.'], Response::HTTP_CONFLICT);
        }

        $filiere
            ->setCode($values['code'])
            ->setIntitule($values['intitule'])
            ->setDescription($values['description']);
        $this->em->flush();

        return $this->json(['filiere' => $this->serializeFiliere($filiere)]);
    }

    #[Route('/filieres/{id}', name: 'organisation_filiere_delete', methods: ['DELETE'])]
    public function deleteFiliere(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }
        $filiere = $this->em->getRepository(Filiere::class)->find($id);
        if (!$filiere) {
            return $this->notFound('Filière introuvable.');
        }
        if (
            $this->em->getRepository(Classe::class)->count(['filiere' => $filiere]) > 0
            || $this->em->getRepository(Matiere::class)->count(['filiere' => $filiere]) > 0
            || $this->em->getRepository(Enseignant::class)->count(['filiere' => $filiere]) > 0
        ) {
            return $this->json(
                ['error' => 'Cette filière est encore liée à des classes, matières ou enseignants.'],
                Response::HTTP_CONFLICT,
            );
        }
        $this->em->remove($filiere);
        $this->em->flush();

        return $this->json(['message' => 'Filière supprimée.']);
    }

    #[Route('/matieres', name: 'organisation_matiere_create', methods: ['POST'])]
    public function createMatiere(#[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }
        $data = $this->decode($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $values = $this->matiereValues($data);
        if ($values instanceof JsonResponse) {
            return $values;
        }
        if ($this->em->getRepository(Matiere::class)->findOneBy(['code' => $values['code']])) {
            return $this->json(['error' => 'Ce code de matière existe déjà.'], Response::HTTP_CONFLICT);
        }
        $filiere = $this->em->getRepository(Filiere::class)->find($values['filiereId']);
        if (!$filiere) {
            return $this->notFound('Filière introuvable.');
        }

        $matiere = (new Matiere())
            ->setCode($values['code'])
            ->setIntitule($values['intitule'])
            ->setCoefficient($values['coefficient'])
            ->setVolumeHoraire($values['volumeHoraire'])
            ->setSemestre($values['semestre'])
            ->setFiliere($filiere);
        $this->em->persist($matiere);
        $this->em->flush();

        return $this->json(['matiere' => $this->serializeMatiere($matiere)], Response::HTTP_CREATED);
    }

    #[Route('/matieres/{id}', name: 'organisation_matiere_update', methods: ['PATCH'])]
    public function updateMatiere(string $id, #[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }
        $matiere = $this->em->getRepository(Matiere::class)->find($id);
        if (!$matiere) {
            return $this->notFound('Matière introuvable.');
        }
        $data = $this->decode($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $values = $this->matiereValues($data);
        if ($values instanceof JsonResponse) {
            return $values;
        }
        $duplicate = $this->em->getRepository(Matiere::class)->findOneBy(['code' => $values['code']]);
        if ($duplicate && $duplicate->getId() !== $matiere->getId()) {
            return $this->json(['error' => 'Ce code de matière existe déjà.'], Response::HTTP_CONFLICT);
        }
        $filiere = $this->em->getRepository(Filiere::class)->find($values['filiereId']);
        if (!$filiere) {
            return $this->notFound('Filière introuvable.');
        }

        $matiere
            ->setCode($values['code'])
            ->setIntitule($values['intitule'])
            ->setCoefficient($values['coefficient'])
            ->setVolumeHoraire($values['volumeHoraire'])
            ->setSemestre($values['semestre'])
            ->setFiliere($filiere);
        $this->em->flush();

        return $this->json(['matiere' => $this->serializeMatiere($matiere)]);
    }

    #[Route('/matieres/{id}', name: 'organisation_matiere_delete', methods: ['DELETE'])]
    public function deleteMatiere(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }
        $matiere = $this->em->getRepository(Matiere::class)->find($id);
        if (!$matiere) {
            return $this->notFound('Matière introuvable.');
        }
        if (
            $this->em->getRepository(Cours::class)->count(['matiere' => $matiere]) > 0
            || $this->em->getRepository(Seance::class)->count(['matiere' => $matiere]) > 0
            || $this->em->getRepository(Note::class)->count(['matiere' => $matiere]) > 0
        ) {
            return $this->json(
                ['error' => 'Cette matière est encore liée à des cours, séances ou notes.'],
                Response::HTTP_CONFLICT,
            );
        }
        $this->em->remove($matiere);
        $this->em->flush();

        return $this->json(['message' => 'Matière supprimée.']);
    }

    #[Route('/annees', name: 'organisation_annee_create', methods: ['POST'])]
    public function createAnnee(#[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }
        $data = $this->decode($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $values = $this->anneeValues($data);
        if ($values instanceof JsonResponse) {
            return $values;
        }
        if ($this->em->getRepository(AnneeAcademique::class)->findOneBy(['libelle' => $values['libelle']])) {
            return $this->json(['error' => 'Cette année académique existe déjà.'], Response::HTTP_CONFLICT);
        }

        $annee = (new AnneeAcademique())
            ->setLibelle($values['libelle'])
            ->setDateDebut($values['dateDebut'])
            ->setDateFin($values['dateFin']);
        $this->setCurrentYear($annee, $values['courante']);
        $this->em->persist($annee);
        $this->em->flush();

        return $this->json(['annee' => $this->serializeAnnee($annee)], Response::HTTP_CREATED);
    }

    #[Route('/annees/{id}', name: 'organisation_annee_update', methods: ['PATCH'])]
    public function updateAnnee(string $id, #[CurrentUser] Utilisateur $user, Request $request): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }
        $annee = $this->em->getRepository(AnneeAcademique::class)->find($id);
        if (!$annee) {
            return $this->notFound('Année académique introuvable.');
        }
        $data = $this->decode($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $values = $this->anneeValues($data);
        if ($values instanceof JsonResponse) {
            return $values;
        }
        $duplicate = $this->em->getRepository(AnneeAcademique::class)->findOneBy(['libelle' => $values['libelle']]);
        if ($duplicate && $duplicate->getId() !== $annee->getId()) {
            return $this->json(['error' => 'Cette année académique existe déjà.'], Response::HTTP_CONFLICT);
        }

        $annee
            ->setLibelle($values['libelle'])
            ->setDateDebut($values['dateDebut'])
            ->setDateFin($values['dateFin']);
        $this->setCurrentYear($annee, $values['courante']);
        $this->em->flush();

        return $this->json(['annee' => $this->serializeAnnee($annee)]);
    }

    #[Route('/annees/{id}', name: 'organisation_annee_delete', methods: ['DELETE'])]
    public function deleteAnnee(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        if (!$user instanceof Administrateur) {
            return $this->forbidden();
        }
        $annee = $this->em->getRepository(AnneeAcademique::class)->find($id);
        if (!$annee) {
            return $this->notFound('Année académique introuvable.');
        }
        if (
            $this->em->getRepository(Classe::class)->count(['anneeAcademique' => $annee]) > 0
            || $this->em->getRepository(Note::class)->count(['annee' => $annee]) > 0
        ) {
            return $this->json(
                ['error' => 'Cette année est encore liée à des classes ou des notes.'],
                Response::HTTP_CONFLICT,
            );
        }
        $this->em->remove($annee);
        $this->em->flush();

        return $this->json(['message' => 'Année académique supprimée.']);
    }

    private function decode(Request $request): array|JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        return is_array($data)
            ? $data
            : $this->json(['error' => 'Corps JSON invalide.'], Response::HTTP_BAD_REQUEST);
    }

    private function filiereValues(array $data): array|JsonResponse
    {
        $code = $data['code'] ?? null;
        $intitule = $data['intitule'] ?? null;
        $description = $data['description'] ?? null;
        if (
            !is_string($code) || trim($code) === '' || mb_strlen(trim($code)) > 20
            || !is_string($intitule) || trim($intitule) === '' || mb_strlen(trim($intitule)) > 150
            || ($description !== null && !is_string($description))
        ) {
            return $this->json(['error' => 'Code, intitulé et description de filière invalides.'], Response::HTTP_BAD_REQUEST);
        }

        return [
            'code' => trim($code),
            'intitule' => trim($intitule),
            'description' => $description === null ? null : trim($description),
        ];
    }

    private function matiereValues(array $data): array|JsonResponse
    {
        $code = $data['code'] ?? null;
        $intitule = $data['intitule'] ?? null;
        $coefficient = $data['coefficient'] ?? null;
        $volumeHoraire = filter_var($data['volumeHoraire'] ?? null, FILTER_VALIDATE_INT);
        $semestre = filter_var($data['semestre'] ?? null, FILTER_VALIDATE_INT);
        $filiereId = filter_var($data['filiereId'] ?? null, FILTER_VALIDATE_INT);
        if (
            !is_string($code) || trim($code) === '' || mb_strlen(trim($code)) > 20
            || !is_string($intitule) || trim($intitule) === '' || mb_strlen(trim($intitule)) > 150
            || !is_numeric($coefficient) || (float) $coefficient <= 0
            || $volumeHoraire === false || $volumeHoraire < 0
            || $semestre === false || !in_array($semestre, [1, 2], true)
            || $filiereId === false
        ) {
            return $this->json(['error' => 'Les attributs requis de la matière sont invalides.'], Response::HTTP_BAD_REQUEST);
        }

        return [
            'code' => trim($code),
            'intitule' => trim($intitule),
            'coefficient' => (float) $coefficient,
            'volumeHoraire' => $volumeHoraire,
            'semestre' => $semestre,
            'filiereId' => $filiereId,
        ];
    }

    private function anneeValues(array $data): array|JsonResponse
    {
        $libelle = $data['libelle'] ?? null;
        $dateDebut = $this->date($data['dateDebut'] ?? null);
        $dateFin = $this->date($data['dateFin'] ?? null);
        $courante = $data['courante'] ?? null;
        if (
            !is_string($libelle) || trim($libelle) === '' || mb_strlen(trim($libelle)) > 20
            || !$dateDebut || !$dateFin || $dateFin <= $dateDebut
            || !is_bool($courante)
        ) {
            return $this->json(['error' => 'Libellé, dates et statut de l’année académique invalides.'], Response::HTTP_BAD_REQUEST);
        }

        return [
            'libelle' => trim($libelle),
            'dateDebut' => $dateDebut,
            'dateFin' => $dateFin,
            'courante' => $courante,
        ];
    }

    private function date(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        return $date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            ? $date
            : null;
    }

    private function setCurrentYear(AnneeAcademique $year, bool $current): void
    {
        if (!$current) {
            $year->cloturer();
            return;
        }
        foreach ($this->em->getRepository(AnneeAcademique::class)->findAll() as $existingYear) {
            $existingYear->cloturer();
        }
        $year->activer();
    }

    private function serializeFiliere(Filiere $filiere): array
    {
        return [
            'id' => $filiere->getId(),
            'code' => $filiere->getCode(),
            'intitule' => $filiere->getIntitule(),
            'description' => $filiere->getDescription(),
        ];
    }

    private function serializeMatiere(Matiere $matiere): array
    {
        return [
            'id' => $matiere->getId(),
            'code' => $matiere->getCode(),
            'intitule' => $matiere->getIntitule(),
            'coefficient' => $matiere->getCoefficient(),
            'volumeHoraire' => $matiere->getVolumeHoraire(),
            'semestre' => $matiere->getSemestre(),
            'filiere' => [
                'id' => $matiere->getFiliere()?->getId(),
                'intitule' => $matiere->getFiliere()?->getIntitule(),
            ],
        ];
    }

    private function serializeAnnee(AnneeAcademique $annee): array
    {
        return [
            'id' => $annee->getId(),
            'libelle' => $annee->getLibelle(),
            'dateDebut' => $annee->getDateDebut()->format('Y-m-d'),
            'dateFin' => $annee->getDateFin()->format('Y-m-d'),
            'courante' => $annee->isCourante(),
        ];
    }

    private function forbidden(): JsonResponse
    {
        return $this->json(['error' => 'Réservé aux administrateurs.'], Response::HTTP_FORBIDDEN);
    }

    private function notFound(string $message): JsonResponse
    {
        return $this->json(['error' => $message], Response::HTTP_NOT_FOUND);
    }
}
