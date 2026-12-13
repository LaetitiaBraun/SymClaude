<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\MotifAnnulation;
use App\Repository\OrderRepository;
use App\Workflow\OrderContext;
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
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Annule les commandes en attente de paiement trop anciennes (ADR 0012 § 4) : transition `cancel`, motif
 * `expiration`, une commande à la fois sous le verrou d'OrderTransitioner (une commande payée entre la
 * sélection et la transition est ignorée). L'email d'annulation part dans la langue de la commande.
 */
#[AsCommand(name: 'app:commandes:expirer', description: 'Annule les commandes en attente de paiement créées il y a plus de N heures (planifié toutes les heures par cron).')]
final class ExpirerCommandesCommand extends Command
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderTransitioner $transitioner,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.commandes.expiration_heures%')]
        private readonly int $heuresParDefaut,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('heures', null, InputOption::VALUE_REQUIRED, 'Âge minimal des commandes à annuler, en heures', (string) $this->heuresParDefaut)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte les commandes concernées sans rien annuler');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $heures = filter_var($input->getOption('heures'), \FILTER_VALIDATE_INT);
        if (false === $heures || $heures < 1) {
            $io->error('L\'option --heures doit être un entier supérieur ou égal à 1.');

            return Command::INVALID;
        }

        $limite = Clock::get()->now()->modify(\sprintf('-%d hours', $heures));
        $ids = $this->orders->findIdsEnAttenteDePaiementCreeesAvant($limite);

        if ((bool) $input->getOption('dry-run')) {
            $io->success(\sprintf('%d commande(s) seraient annulée(s) (en attente de paiement depuis plus de %d heure(s)).', \count($ids), $heures));

            return Command::SUCCESS;
        }

        $annulees = 0;
        $ignorees = 0;
        foreach ($ids as $id) {
            $order = $this->orders->find($id);
            if (null === $order) {
                ++$ignorees;
                continue;
            }

            try {
                $appliquee = $this->transitioner->appliquer($order, OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Expiration]);
            } catch (\Throwable $e) {
                // L'EntityManager est fermé par la transaction annulée : on s'arrête, la prochaine exécution reprendra.
                $this->logger->error('Expiration d\'une commande impossible.', ['order' => $id, 'exception' => $e::class]);
                $io->error(\sprintf('Échec sur la commande %s : %s. Arrêt (%d annulée(s) avant l\'échec).', $id, $e::class, $annulees));

                return Command::FAILURE;
            }

            if ($appliquee) {
                ++$annulees;
                $this->logger->info('Commande expirée.', ['order' => $id]);
            } else {
                ++$ignorees;
            }
            $this->entityManager->clear();
        }

        $io->success(\sprintf('%d commande(s) annulée(s), %d ignorée(s) (en attente de paiement depuis plus de %d heure(s)).', $annulees, $ignorees, $heures));

        return Command::SUCCESS;
    }
}
