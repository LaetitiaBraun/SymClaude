<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\PurgeComptesNonConfirmes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:comptes:purger-non-confirmes', description: 'Supprime les comptes dont l\'email n\'a jamais été confirmé (sans commande, hors administrateurs).')]
final class PurgerComptesNonConfirmesCommand extends Command
{
    public function __construct(private readonly PurgeComptesNonConfirmes $purge)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('jours', null, InputOption::VALUE_REQUIRED, 'Âge minimal des comptes à supprimer, en jours', '7')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte les comptes concernés sans rien supprimer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $jours = filter_var($input->getOption('jours'), \FILTER_VALIDATE_INT);
        if (false === $jours || $jours < 1) {
            $io->error('L\'option --jours doit être un entier supérieur ou égal à 1.');

            return Command::INVALID;
        }

        $simulation = (bool) $input->getOption('dry-run');
        $nombre = $this->purge->purger($jours, $simulation);

        $io->success(\sprintf(
            $simulation ? '%d compte(s) seraient supprimé(s) (créés il y a plus de %d jour(s), non confirmés, sans commande).' : '%d compte(s) supprimé(s) (créés il y a plus de %d jour(s), non confirmés, sans commande).',
            $nombre,
            $jours,
        ));

        return Command::SUCCESS;
    }
}
