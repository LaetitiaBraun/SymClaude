<?php

declare(strict_types=1);

namespace App\Command;

use App\Exception\CreationAdministrateurException;
use App\Service\Admin\CreationAdministrateur;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:admin:creer', description: 'Crée un compte administrateur (email vérifié, mot de passe saisi masqué ou généré).')]
final class CreerAdminCommand extends Command
{
    public function __construct(private readonly CreationAdministrateur $creation)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, "Adresse email de l'administrateur")
            ->addOption('aleatoire', null, InputOption::VALUE_NONE, 'Générer un mot de passe fort, affiché une seule fois');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $genere = (bool) $input->getOption('aleatoire');

        $motDePasse = $genere ? $this->creation->genererMotDePasse() : $this->saisirMotDePasse($io);
        if (null === $motDePasse) {
            $io->error('Mot de passe absent ou différent de sa confirmation (utilisez --aleatoire hors terminal interactif).');

            return Command::FAILURE;
        }

        try {
            $this->creation->creer((string) $input->getArgument('email'), $motDePasse);
        } catch (CreationAdministrateurException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success('Compte administrateur créé (email vérifié).');
        if ($genere) {
            $io->writeln('Mot de passe généré, affiché une seule fois : '.$motDePasse);
        }

        return Command::SUCCESS;
    }

    /**
     * Saisie masquée, deux fois : rien dans l'historique du shell ni dans la liste des processus.
     */
    private function saisirMotDePasse(SymfonyStyle $io): ?string
    {
        $question = (new Question('Mot de passe'))->setHidden(true)->setHiddenFallback(false);
        $premier = $io->askQuestion($question);
        $confirmation = $io->askQuestion((new Question('Confirmez le mot de passe'))->setHidden(true)->setHiddenFallback(false));

        if (!\is_string($premier) || '' === $premier || $premier !== $confirmation) {
            return null;
        }

        return $premier;
    }
}
