<?php

declare(strict_types=1);

namespace App\Tests\Functional\Langue;

use App\EventSubscriber\RedirectionAccueilSubscriber;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Détection de la langue de l'accueil et cookie `langue` (ADR 0010 § 1, lot 5).
 */
#[CoversClass(RedirectionAccueilSubscriber::class)]
final class DetectionDeLangueTest extends WebTestCase
{
    private function demander(KernelBrowser $client, string $uri, ?string $acceptLanguage, ?string $cookie = null, string $methode = 'GET'): void
    {
        if (null !== $cookie) {
            $client->getCookieJar()->set(new Cookie('langue', $cookie));
        }
        $serveur = null === $acceptLanguage ? [] : ['HTTP_ACCEPT_LANGUAGE' => $acceptLanguage];
        $client->request($methode, $uri, [], [], $serveur);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function redirections(): iterable
    {
        yield 'anglais seul' => ['en', '/en/'];
        yield 'anglais régional' => ['en-GB,en;q=0.9', '/en/'];
        yield 'japonais seul' => ['ja', '/ja/'];
        yield 'japonais régional' => ['ja-JP,ja;q=0.9,en;q=0.8', '/ja/'];
        yield 'q-values : ja devant en' => ['en;q=0.5,ja;q=0.9', '/ja/'];
        yield 'q-values : en devant fr' => ['fr;q=0.4,en;q=0.8', '/en/'];
        yield 'langue non gérée puis anglais' => ['de,en;q=0.5', '/en/'];
    }

    #[Test]
    #[DataProvider('redirections')]
    public function lAccueilEstRedirigeSelonAcceptLanguage(string $entete, string $cible): void
    {
        $client = static::createClient();
        $this->demander($client, '/', $entete);

        self::assertResponseStatusCodeSame(302);
        self::assertSame($cible, $client->getResponse()->headers->get('Location'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sansRedirection(): iterable
    {
        yield 'aucun en-tête' => [''];
        yield 'français' => ['fr-FR,fr;q=0.9'];
        yield 'français devant anglais' => ['fr,en;q=0.5'];
        yield 'langue non gérée seule' => ['de-DE,de;q=0.9'];
        yield 'joker' => ['*'];
    }

    #[Test]
    #[DataProvider('sansRedirection')]
    public function sansPreferenceAnglaiseOuJaponaiseLAccueilFrancaisSAffiche(string $entete): void
    {
        $client = static::createClient();
        $this->demander($client, '/', $entete);

        self::assertResponseIsSuccessful();
    }

    #[Test]
    #[DataProvider('langues')]
    public function unCookieValideDecideDeLaLangueDeLAccueil(string $cookie, string $entete, int $statut, ?string $cible): void
    {
        $client = static::createClient();
        $this->demander($client, '/', $entete, $cookie);

        self::assertResponseStatusCodeSame($statut);
        self::assertSame($cible, $client->getResponse()->headers->get('Location'));
    }

    /**
     * @return iterable<string, array{string, string, int, ?string}>
     */
    public static function langues(): iterable
    {
        yield 'cookie fr, navigateur ja : pas de redirection' => ['fr', 'ja', 200, null];
        yield 'cookie fr, navigateur en : pas de redirection' => ['fr', 'en', 200, null];
        yield 'cookie fr, sans Accept-Language : pas de redirection' => ['fr', '', 200, null];
        yield 'cookie en, navigateur ja : redirection vers /en/' => ['en', 'ja', 302, '/en/'];
        yield 'cookie ja, navigateur en : redirection vers /ja/' => ['ja', 'en', 302, '/ja/'];
        yield 'cookie en, navigateur fr : redirection vers /en/' => ['en', 'fr', 302, '/en/'];
        yield 'cookie ja, sans Accept-Language : redirection vers /ja/' => ['ja', '', 302, '/ja/'];
    }

    #[Test]
    public function unCookieInvalideEstIgnore(): void
    {
        $client = static::createClient();
        foreach (['de', 'EN', '', 'en/../x', '<script>'] as $valeur) {
            $client->getCookieJar()->clear();
            $this->demander($client, '/', 'ja', $valeur);

            self::assertResponseStatusCodeSame(302, \sprintf('Cookie « %s » ignoré : la détection s\'applique.', $valeur));
            self::assertSame('/ja/', $client->getResponse()->headers->get('Location'));
        }
    }

    #[Test]
    public function unCookieEnTableauEstIgnoreSansErreur(): void
    {
        $client = static::createClient();
        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'ja', 'HTTP_COOKIE' => 'langue[]=fr']);

        self::assertResponseStatusCodeSame(302);
        self::assertSame('/ja/', $client->getResponse()->headers->get('Location'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function autresPages(): iterable
    {
        yield 'catalogue anglais' => ['/en/'];
        yield 'catalogue japonais' => ['/ja/'];
        yield 'panier' => ['/panier'];
        yield 'connexion' => ['/connexion'];
        yield 'mentions légales' => ['/mentions-legales'];
        yield 'accueil avec page' => ['/?page=1'];
        yield 'accueil avec autre paramètre' => ['/?q=1'];
    }

    #[Test]
    #[DataProvider('autresPages')]
    public function lesAutresPagesNeSontJamaisRedirigees(string $uri): void
    {
        $client = static::createClient();
        $this->demander($client, $uri, 'ja');

        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function uneRequeteNonGetNEstPasRedirigee(): void
    {
        $client = static::createClient();
        $this->demander($client, '/', 'ja', null, 'POST');

        self::assertNotSame(302, $client->getResponse()->getStatusCode());
        self::assertNull($client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function uneRequeteHeadEstRedirigeeCommeUneRequeteGet(): void
    {
        $client = static::createClient();
        $this->demander($client, '/', 'ja', null, 'HEAD');

        self::assertResponseStatusCodeSame(302);
    }

    #[Test]
    public function laRedirectionEtLAccueilPortentVary(): void
    {
        $client = static::createClient();
        $this->demander($client, '/', 'ja');
        self::assertSame(['Accept-Language', 'Cookie'], $client->getResponse()->getVary());

        $this->demander($client, '/', 'fr');
        self::assertResponseIsSuccessful();
        self::assertSame(['Accept-Language', 'Cookie'], $client->getResponse()->getVary());
    }

    #[Test]
    public function laRedirectionNePoseAucunCookieEtAucuneSession(): void
    {
        $client = static::createClient();
        $this->demander($client, '/', 'ja');

        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }

    #[Test]
    public function leSelecteurPorteLesAttributsStimulusQuiPosentLeCookie(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en/');

        self::assertCount(1, $crawler->filter('.lang-switch[data-controller="langue"]'));
        foreach (['fr', 'en', 'ja'] as $code) {
            $lien = $crawler->filter(\sprintf('.lang-switch a[data-langue-code-param="%s"]', $code));
            self::assertCount(1, $lien, \sprintf('Lien « %s » attendu.', $code));
            self::assertSame('click->langue#memoriser', $lien->attr('data-action'));
            // Turbo ne doit ni précharger ni intercepter ces liens (réponse périmée de « / » avec un cookie d'une autre langue).
            self::assertSame('false', $lien->attr('data-turbo'), \sprintf('Turbo doit être désactivé sur le lien « %s ».', $code));
            self::assertSame('false', $lien->attr('data-turbo-prefetch'));
        }
    }

    #[Test]
    public function leControleurStimulusPoseLeCookieAvecLesBonsAttributsEtSansScriptEnLigne(): void
    {
        $js = (string) file_get_contents(\dirname(__DIR__, 3).'/assets/controllers/langue_controller.js');

        foreach (['langue=${code}', 'Path=/', 'Max-Age=31536000', 'SameSite=Lax', '; Secure', "'https:'"] as $attendu) {
            self::assertStringContainsString($attendu, $js);
        }
        self::assertStringNotContainsString('HttpOnly', $js);
        self::assertStringNotContainsString('fetch(', $js);
    }

    #[Test]
    public function laMentionDuJaponaisNonRelusAffichePiedDePageSeulementEnJaponais(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/ja/');
        self::assertCount(1, $crawler->filter('footer .footer-note'));
        self::assertStringContainsString('ネイティブスピーカー', $crawler->filter('footer .footer-note')->text());

        foreach (['/', '/en/'] as $url) {
            $crawler = $client->request('GET', $url, [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
            self::assertCount(0, $crawler->filter('footer .footer-note'), $url);
        }
    }
}
