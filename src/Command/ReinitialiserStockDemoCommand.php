<?php

declare(strict_types=1);

namespace App\Command;

use App\Demo\ReinitialisationStockDeDemo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:demo:reinitialiser-stock', description: 'Remet le stock des seuls pianos de démo à leur valeur initiale (planifié toutes les heures par cron).')]
final class ReinitialiserStockDemoCommand extends Command
{
    public function __construct(private readonly ReinitialisationStockDeDemo $reinitialisation)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->success(\sprintf('Stock des pianos de démo remis à niveau : %d ligne(s) modifiée(s).', $this->reinitialisation->reinitialiser()));

        return Command::SUCCESS;
    }
}
