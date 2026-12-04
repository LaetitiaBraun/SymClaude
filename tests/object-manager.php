<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

// Chargeur du gestionnaire d'entités pour phpstan-doctrine (environnement de dev).
require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

$noyau = new Kernel('dev', true);
$noyau->boot();

return $noyau->getContainer()->get('doctrine')->getManager();
