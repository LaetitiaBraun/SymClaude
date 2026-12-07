<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Le code exécuté en production ne doit rien référencer des paquets `--dev` (ADR 0009) : seuls
 * `src/DataFixtures`, `src/Factory` et `src/Story` (exclus du conteneur en `prod`) peuvent utiliser
 * Foundry ou le bundle de fixtures.
 */
final class RegleDemoTest extends TestCase
{
    private const DOSSIERS_AUTORISES = ['DataFixtures', 'Factory', 'Story'];

    #[Test]
    public function aucuneReferenceAFoundryNiAuxFixturesHorsDesDossiersDeDemo(): void
    {
        $fautifs = [];
        foreach (Finder::create()->files()->in(\dirname(__DIR__, 2).'/src')->name('*.php') as $fichier) {
            $dossier = explode('/', $fichier->getRelativePathname())[0];
            if (\in_array($dossier, self::DOSSIERS_AUTORISES, true)) {
                continue;
            }
            if (1 === preg_match('/Zenstruck\\\\Foundry|Doctrine\\\\Bundle\\\\FixturesBundle|App\\\\(DataFixtures|Factory|Story)\\\\/', $fichier->getContents())) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, 'Foundry, le bundle de fixtures et les dossiers de démo ne se référencent que depuis src/DataFixtures, src/Factory et src/Story.');
    }

    #[Test]
    public function leConteneurDeProductionExclutLesDossiersDeDemo(): void
    {
        $services = (string) file_get_contents(\dirname(__DIR__, 2).'/config/services.yaml');

        foreach (self::DOSSIERS_AUTORISES as $dossier) {
            self::assertStringContainsString("'../src/$dossier/'", $services, "src/$dossier doit être exclu en when@prod.");
        }
    }
}
