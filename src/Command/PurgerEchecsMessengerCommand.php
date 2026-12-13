<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Supprime les messages Messenger en échec (file `failed`) de plus de N jours : ils contiennent le destinataire
 * et le corps des emails (données personnelles, audit B1 de l'étape 16). Les autres files ne sont pas touchées.
 */
#[AsCommand(name: 'app:messenger:purger-echecs', description: 'Supprime les messages Messenger en échec de plus de N jours (planifié chaque jour par cron).')]
final class PurgerEchecsMessengerCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('jours', null, InputOption::VALUE_REQUIRED, 'Âge minimal des messages à supprimer, en jours', '30')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte les messages concernés sans rien supprimer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $jours = filter_var($input->getOption('jours'), \FILTER_VALIDATE_INT);
        if (false === $jours || $jours < 1) {
            $io->error('L\'option --jours doit être un entier supérieur ou égal à 1.');

            return Command::INVALID;
        }

        $limite = Clock::get()->now()->modify(\sprintf('-%d days', $jours))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $parametres = ['file' => 'failed', 'limite' => $limite];

        if ((bool) $input->getOption('dry-run')) {
            $nombre = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = :file AND created_at < :limite', $parametres);
            $io->success(\sprintf('%d message(s) en échec seraient supprimé(s) (de plus de %d jour(s)).', $nombre, $jours));

            return Command::SUCCESS;
        }

        $nombre = (int) $this->connection->executeStatement('DELETE FROM messenger_messages WHERE queue_name = :file AND created_at < :limite', $parametres);
        $io->success(\sprintf('%d message(s) en échec supprimé(s) (de plus de %d jour(s)).', $nombre, $jours));

        return Command::SUCCESS;
    }
}
