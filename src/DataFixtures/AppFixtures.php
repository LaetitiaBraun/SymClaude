<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Story\AppStory;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Point d'entrée de `doctrine:fixtures:load -n`.
 *
 * L'attribut #[AsFixture] de Foundry n'enregistre la story que pour `--group=main` :
 * sans groupe, seule cette classe est exécutée, d'où l'appel explicite à la story.
 */
class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        AppStory::load();
    }
}
