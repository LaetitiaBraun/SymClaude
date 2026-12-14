<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Le paiement ne démarre jamais sur un GET (ADR 0013 § 2) : avec Stripe, chaque appel crée une session chez Stripe.
 * `startPayment()` et `DemarragePaiementService::demarrer()` ne sont appelés, dans les contrôleurs, que depuis
 * une action en `methods: ['POST']`.
 */
final class RegleDemarragePaiementTest extends TestCase
{
    #[Test]
    public function aucunControleurNeDemarreLePaiementHorsPost(): void
    {
        $appels = 0;
        $fautifs = [];
        foreach (Finder::create()->files()->in(\dirname(__DIR__, 2).'/src/Controller')->name('*.php') as $fichier) {
            // Une portion par attribut #[Route(...)] : le code qui suit appartient à cette action.
            $portions = preg_split('/(?=#\[Route\()/', $fichier->getContents()) ?: [];
            foreach (\array_slice($portions, 1) as $portion) {
                if (1 !== preg_match('/->startPayment\(|->demarrer\(/', $portion)) {
                    continue;
                }
                ++$appels;
                $entete = explode('function', $portion, 2)[0];
                if (1 !== preg_match('/methods:\s*\[\s*\'POST\'\s*\]/', $entete)) {
                    $fautifs[] = $fichier->getRelativePathname();
                }
            }
        }

        self::assertGreaterThanOrEqual(2, $appels, 'Les deux démarrages (validation de commande et bouton « Payer ») doivent être trouvés.');
        self::assertSame([], $fautifs, 'Le démarrage du paiement est réservé aux actions POST.');
    }

    #[Test]
    public function lePaiementNEstJamaisDemarreDepuisUnGabaritNiUneExtensionTwig(): void
    {
        $fautifs = [];
        foreach (Finder::create()->files()->in(\dirname(__DIR__, 2).'/templates')->name('*.twig') as $fichier) {
            if (str_contains($fichier->getContents(), 'startPayment')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }
        foreach (Finder::create()->files()->in(\dirname(__DIR__, 2).'/src/Twig')->name('*.php') as $fichier) {
            if (str_contains($fichier->getContents(), 'startPayment')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs);
    }
}
