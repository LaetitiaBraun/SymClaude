<?php

declare(strict_types=1);

namespace App\Command;

use App\Demo\InstallateurDeDemo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:demo:installer', description: 'Installe le catalogue de démo (2 catégories, 24 pianos avec images), sans aucun compte. Idempotente.')]
final class InstallerDemoCommand extends Command
{
    public function __construct(private readonly InstallateurDeDemo $installateur)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $resultat = $this->installateur->installer();

        $io->success(\sprintf(
            'Catalogue de démo : %d catégorie(s) créée(s), %d piano(s) créé(s), %d déjà présent(s).',
            $resultat->categoriesCreees,
            $resultat->pianosCrees,
            $resultat->pianosIgnores,
        ));

        return Command::SUCCESS;
    }
}
