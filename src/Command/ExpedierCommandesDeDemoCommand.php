<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\OrderRepository;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Expédie automatiquement les commandes payées depuis plus de N minutes, pour que le parcours de la démo
 * aille jusqu'à l'expédition sans intervention (ADR 0012 § 2). Même chemin que le back-office : transition
 * `ship` par OrderTransitioner, transporteur et numéro de suivi posés par OrderShippedSubscriber, email
 * d'expédition par OrderStatusEmailSubscriber.
 */
#[AsCommand(name: 'app:demo:expedier-commandes', description: 'Expédie les commandes payées depuis plus de N minutes (démo ; planifié toutes les 15 minutes par cron).')]
final class ExpedierCommandesDeDemoCommand extends Command
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderTransitioner $transitioner,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('minutes', null, InputOption::VALUE_REQUIRED, 'Ancienneté minimale du paiement, en minutes', '15')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte les commandes concernées sans rien expédier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $minutes = filter_var($input->getOption('minutes'), \FILTER_VALIDATE_INT);
        if (false === $minutes || $minutes < 1) {
            $io->error('L\'option --minutes doit être un entier supérieur ou égal à 1.');

            return Command::INVALID;
        }

        $limite = Clock::get()->now()->modify(\sprintf('-%d minutes', $minutes));
        $ids = $this->orders->findIdsPayeesAvant($limite);

        if ((bool) $input->getOption('dry-run')) {
            $io->success(\sprintf('%d commande(s) seraient expédiée(s) (payées depuis plus de %d minute(s)).', \count($ids), $minutes));

            return Command::SUCCESS;
        }

        $expediees = 0;
        $ignorees = 0;
        foreach ($ids as $id) {
            $order = $this->orders->find($id);
            if (null === $order) {
                ++$ignorees;
                continue;
            }

            try {
                $appliquee = $this->transitioner->appliquer($order, OrderTransition::SHIP);
            } catch (\Throwable $e) {
                $this->logger->error('Expédition de démo impossible.', ['order' => $id, 'exception' => $e::class]);
                $io->error(\sprintf('Échec sur la commande %s : %s. Arrêt (%d expédiée(s) avant l\'échec).', $id, $e::class, $expediees));

                return Command::FAILURE;
            }

            if ($appliquee) {
                ++$expediees;
                $this->logger->info('Commande de démo expédiée.', ['order' => $id]);
            } else {
                ++$ignorees;
            }
            $this->entityManager->clear();
        }

        $io->success(\sprintf('%d commande(s) expédiée(s), %d ignorée(s) (payées depuis plus de %d minute(s)).', $expediees, $ignorees, $minutes));

        return Command::SUCCESS;
    }
}
