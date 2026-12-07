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

    #[Test]
    public function laPolitiqueEstBloquanteEtSansRepliDangereux(): void
    {
        // Commentaires retirés : seules les directives actives comptent.
        $config = (string) preg_replace('/^\s*#.*$/m', '', (string) file_get_contents(\dirname(__DIR__, 2).'/config/packages/nelmio_security.yaml'));

        self::assertMatchesRegularExpression('/^        enforce:/m', $config, 'La politique doit être dans la section `enforce`.');
        self::assertDoesNotMatchRegularExpression('/^        report:/m', $config, 'Plus de section `report` (Report-Only) : la politique est bloquante.');
        self::assertStringContainsString('report-uri', $config, 'Les violations restent signalées.');
        self::assertStringNotContainsString('style-src-attr', $config);
        self::assertStringNotContainsString('unsafe-inline', $config);
        self::assertStringNotContainsString('unsafe-eval', $config);
        self::assertStringNotContainsString('strict-dynamic', $config);
        // upgrade-insecure-requests casserait http://localhost : seulement en `when@prod`.
        self::assertSame(1, preg_match('/^when@prod:.*upgrade-insecure-requests: true/ms', $config));
        self::assertStringNotContainsString('upgrade-insecure-requests', explode('when@prod:', $config)[0]);
    }

    #[Test]
    public function lesGabaritsNePortentNiScriptNiStyleEnLigneSansNonceNiGestionnaireDEvenement(): void
    {
        $racine = \dirname(__DIR__, 2).'/templates';
        $fautifs = [];
        foreach (Finder::create()->files()->in($racine)->name('*.twig')->notPath('emails')->notPath('bundles') as $fichier) {
            $contenu = (string) preg_replace('/\{#.*?#\}/s', '', $fichier->getContents());
            if (1 === preg_match('/<(script|style)(?![^>]*\b(src|nonce)=)[^>]*>/i', $contenu)
                || 1 === preg_match('/\son[a-z]+\s*=\s*["\']/i', $contenu)) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, 'Un <script>/<style> en ligne sans nonce, ou un onclick=…, serait bloqué par la CSP.');
    }

    #[Test]
    public function laBaliseMetaDuNonceAutoriseScriptsEtStylesDeTurbo(): void
    {
        $base = (string) file_get_contents(\dirname(__DIR__, 2).'/templates/base.html.twig');

        self::assertStringContainsString('<meta name="csp-nonce"', $base);
        self::assertStringContainsString("csp_nonce('style')", $base, 'Sans csp_nonce(\'style\'), nelmio n\'ajoute pas le nonce à style-src : la barre de Turbo est bloquée.');
        self::assertStringContainsString("csp_nonce('script')", $base);
    }
}
