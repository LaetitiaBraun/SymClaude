<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Règles liées à la politique de sécurité du contenu (ADR 0008, § 9).
 */
final class RegleCspTest extends TestCase
{
    #[Test]
    public function aucunGabaritNePorteUnAttributStyleHorsEmailsEtSurchargesDuBundle(): void
    {
        $racine = \dirname(__DIR__, 2).'/templates';
        $fautifs = [];
        foreach (Finder::create()->files()->in($racine)->name('*.twig')->notPath('emails')->notPath('bundles') as $fichier) {
            if (1 === preg_match('/\sstyle\s*=/i', $fichier->getContents())) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, 'Un attribut style serait refusé par la CSP : utiliser une classe CSS (ou data-* + CSSOM).');
    }

    #[Test]
    public function aucuneFeuilleDeStyleNEstImporteeDepuisJavaScript(): void
    {
        $racine = \dirname(__DIR__, 2).'/assets';
        $fautifs = [];
        foreach (Finder::create()->files()->in($racine)->name('*.js') as $fichier) {
            if (1 === preg_match('/import\s+[\'"][^\'"]+\.css[\'"]/', $fichier->getContents())) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }
        self::assertSame([], $fautifs, 'Un import CSS produit une entrée data:application/javascript, refusée par script-src.');

        $controleurs = json_decode((string) file_get_contents($racine.'/../assets/controllers.json'), true, 512, \JSON_THROW_ON_ERROR);
        foreach ($controleurs['controllers'] as $paquet => $definitions) {
            foreach ($definitions as $nom => $definition) {
                foreach ($definition['autoimport'] ?? [] as $fichier => $actif) {
                    if (str_ends_with($fichier, '.css')) {
                        self::assertFalse($actif, \sprintf('Auto-import CSS actif pour %s/%s : %s.', $paquet, $nom, $fichier));
                    }
                }
            }
        }
    }
}
