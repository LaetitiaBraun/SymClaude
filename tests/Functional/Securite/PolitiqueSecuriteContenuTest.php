<?php

declare(strict_types=1);

namespace App\Tests\Functional\Securite;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Politique de sécurité du contenu bloquante (ADR 0008, § 9 ; ADR 0009, A4).
 */
final class PolitiqueSecuriteContenuTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const ENTETE = 'Content-Security-Policy';

    #[Test]
    public function laPageDAccueilPorteLaPolitiqueCompleteSansDirectiveDangereuse(): void
    {
        $client = static::createClient();
        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        $politique = $this->politique($client);
        self::assertStringContainsString("default-src 'none'", $politique);
        self::assertStringContainsString("script-src 'self' 'nonce-", $politique);
        self::assertStringContainsString('report-uri /csp-rapport', $politique);
        self::assertStringContainsString("frame-ancestors 'none'", $politique);
        self::assertStringNotContainsString('style-src-attr', $politique);
        self::assertStringNotContainsString("'unsafe-eval'", $politique);
        self::assertStringNotContainsString("'strict-dynamic'", $politique);
        self::assertStringNotContainsString('unsafe-inline', $this->directive($politique, 'script-src'));
        self::assertStringNotContainsString('data:', $this->directive($politique, 'script-src'));
        self::assertNull($client->getResponse()->headers->get('Content-Security-Policy-Report-Only'), 'La politique est bloquante : plus d\'en-tête Report-Only.');
        self::assertStringNotContainsString('upgrade-insecure-requests', $politique, 'Réservé à la production (http://localhost en dev et test).');
    }

    #[Test]
    public function leNonceDeLEnteteEstCeluiDesScriptsEnLigneEtDeLaBaliseMeta(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        $nonce = $this->nonce($this->politique($client));

        self::assertSame($nonce, $crawler->filter('meta[name="csp-nonce"]')->attr('content'));
        $enLigne = $crawler->filter('script:not([src])');
        self::assertGreaterThan(0, $enLigne->count(), 'L\'importmap en ligne est attendue.');
        foreach ($enLigne as $script) {
            \assert($script instanceof \DOMElement);
            self::assertSame($nonce, $script->getAttribute('nonce'), 'Tout script en ligne doit porter le nonce.');
        }

        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertNotSame($nonce, $this->nonce($this->politique($client)), 'Le nonce doit changer à chaque requête.');
    }

    #[Test]
    public function leNonceDeLaBaliseMetaAutoriseAussiLaFeuilleDeStyleDeTurbo(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        $politique = $this->politique($client);

        // Turbo lit <meta name="csp-nonce"> pour sa barre de progression (<style nonce>) : style-src doit porter ce nonce.
        $nonceMeta = $crawler->filter('meta[name="csp-nonce"]')->attr('content');
        self::assertNotEmpty($nonceMeta);
        self::assertStringContainsString("'nonce-".$nonceMeta."'", $this->directive($politique, 'style-src'));
        self::assertStringContainsString("'nonce-".$nonceMeta."'", $this->directive($politique, 'script-src'));
        self::assertStringNotContainsString('unsafe-inline', $this->directive($politique, 'style-src'));
    }

    #[Test]
    public function laPageNeChargeAucuneRessourceTiersEtServLesStylesParLink(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        $html = (string) $client->getResponse()->getContent();

        self::assertStringNotContainsString('ga.jspm.io', $html);
        self::assertStringNotContainsString('data:application/javascript', $html);
        self::assertStringNotContainsString('<style', $html);

        $positionTheme = strpos($html, '<script src="/js/theme-init.js"></script>');
        $positionCss = strpos($html, '<link rel="stylesheet"');
        self::assertNotFalse($positionTheme, 'Le script du thème doit être un fichier synchrone.');
        self::assertNotFalse($positionCss);
        self::assertLessThan($positionCss, $positionTheme, 'Le script du thème précède les feuilles de style.');
        self::assertCount(0, $crawler->filter('script[src="/js/theme-init.js"][defer], script[src="/js/theme-init.js"][type="module"]'));
        self::assertGreaterThan(0, $crawler->filter('link[rel="stylesheet"][href*="app-"]')->count());
    }

    #[Test]
    public function leFichierDuThemeExisteEtLitLeChoixMemorise(): void
    {
        $contenu = (string) file_get_contents(\dirname(__DIR__, 3).'/public/js/theme-init.js');

        self::assertStringContainsString("localStorage.getItem('theme')", $contenu);
        self::assertStringContainsString('document.documentElement.dataset.theme', $contenu);
    }

    #[Test]
    public function leDetailDUnPianoUtiliseDataPosEtAucunAttributStyle(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['category' => CategoryFactory::createOne()]);

        $crawler = $client->request('GET', '/piano/'.$produit->getId());
        $html = (string) $client->getResponse()->getContent();

        self::assertResponseIsSuccessful();
        self::assertCount(20, $crawler->filter('[data-pos]'));
        self::assertStringNotContainsString('style="--pos', $html);
        self::assertCount(0, $crawler->filter('[style]'), 'Aucun attribut style dans la page publique.');
        self::assertStringContainsString('placeholder--paysage', $html);
        self::assertNotNull($client->getResponse()->headers->get(self::ENTETE));
    }

    #[Test]
    public function leBackOfficePorteLEnteteEtSesScriptsEnLigneLeNonce(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create(['email' => 'admin-'.bin2hex(random_bytes(5)).'@example.com']));

        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $nonce = $this->nonce($this->politique($client));
        foreach ($crawler->filter('script:not([src])') as $script) {
            \assert($script instanceof \DOMElement);
            self::assertSame($nonce, $script->getAttribute('nonce'), 'Les gardes csp_nonce d\'EasyAdmin doivent être actives.');
        }
        foreach ($crawler->filter('style') as $style) {
            \assert($style instanceof \DOMElement);
            self::assertSame($nonce, $style->getAttribute('nonce'));
        }
        self::assertStringContainsString("script-src 'self' 'nonce-", $this->politique($client));
    }

    private function politique(KernelBrowser $client): string
    {
        $politique = $client->getResponse()->headers->get(self::ENTETE);
        self::assertNotNull($politique, 'L\'en-tête '.self::ENTETE.' est attendu.');

        return $politique;
    }

    private function directive(string $politique, string $nom): string
    {
        foreach (explode(';', $politique) as $directive) {
            if (str_starts_with(trim($directive), $nom.' ')) {
                return trim($directive);
            }
        }
        self::fail('Directive absente : '.$nom);
    }

    private function nonce(string $politique): string
    {
        self::assertSame(1, preg_match("/script-src [^;]*'nonce-([^']+)'/", $politique, $m));

        return $m[1];
    }
}
