<?php

namespace App\Command;

use App\Entity\Classe;
use App\Entity\Enseignant;
use App\Entity\Matiere;
use App\Entity\Seance;
use App\Enum\JourSemaine;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:seed-seances', description: 'Cree des seances de demonstration')]
class SeedSeancesCommand extends Command
{
    public function __construct(private EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->em->getRepository(Seance::class)->findOneBy([])) {
            $output->writeln('Seances deja presentes, rien a faire.');
            return Command::SUCCESS;
        }

        $classe = $this->em->getRepository(Classe::class)->findOneBy(['code' => 'L2-INFO-A']);
        $prof = $this->em->getRepository(Enseignant::class)->findOneBy(['matricule' => 'ENS001']);
        $algo = $this->em->getRepository(Matiere::class)->findOneBy(['code' => 'ALGO']);
        $bdd = $this->em->getRepository(Matiere::class)->findOneBy(['code' => 'BDD']);

        if (!$classe || !$prof || !$algo || !$bdd) {
            $output->writeln('Lancez d abord : app:seed puis app:seed-cours');
            return Command::FAILURE;
        }

        $seances = [
            [JourSemaine::LUNDI, '09:00', '10:30', $algo, 'B12'],
            [JourSemaine::MARDI, '11:00', '12:30', $bdd, 'Lab 02'],
            [JourSemaine::MERCREDI, '09:00', '10:30', $algo, 'B12'],
            [JourSemaine::JEUDI, '14:30', '16:00', $bdd, 'Lab 02'],
        ];

        foreach ($seances as [$jour, $debut, $fin, $matiere, $salle]) {
            $seance = (new Seance())
                ->setClasse($classe)
                ->setMatiere($matiere)
                ->setEnseignant($prof)
                ->setJour($jour)
                ->setHeureDebut(new \DateTime($debut))
                ->setHeureFin(new \DateTime($fin))
                ->setSalle($salle);
            $this->em->persist($seance);
        }
        $this->em->flush();

        $output->writeln('OK: 4 seances creees.');
        return Command::SUCCESS;
    }
}