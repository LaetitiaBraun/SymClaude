<?php

declare(strict_types=1);

namespace App\Tests\Functional\Langue;

use App\EventSubscriber\LocaleDesErreursSubscriber;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\Security\AideAuthentification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Socle de langue (ADR 0010, lot 1) : routes localisées, sélecteur, hreflang, erreurs, accès protégés.
 */
final class SocleDeLangueTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pagesPubliques(): iterable
    {
        foreach (['fr' => '', 'en' => '/en', 'ja' => '/ja'] as $code => $prefixe) {
            foreach (['/', '/panier', '/connexion', '/inscription', '/mot-de-passe-oublie', '/mot-de-passe-oublie/email-envoye', '/mentions-legales', '/donnees-personnelles'] as $chemin) {
                $url = '/' === $chemin ? ('' === $prefixe ? '/' : $prefixe.'/') : $prefixe.$chemin;
                yield $code.' '.$chemin => [$url, $code];
            }
        }
    }

    #[Test]
    #[DataProvider('pagesPubliques')]
    public function chaquePagePubliqueRepondDansSaLangue(string $url, string $code): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $url, [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSame($code, $crawler->filter('html')->attr('lang'));
        self::assertResponseHeaderSame('Content-Language', $code);
        self::assertCount(3, $crawler->filter('.lang-switch a'));
        self::assertSelectorCount(1, '.lang-switch a[aria-current="true"][lang="'.$code.'"]');
    }

    #[Test]
    public function lePianoDetailEtLeSelecteurConserventLaPageEtLaRequete(): void
    {
        $client = static::createClient();
        $piano = ProductFactory::createOne(['category' => CategoryFactory::createOne()]);
        $id = $piano->getId()->toRfc4122();

        $crawler = $client->request('GET', '/en/piano/'.$id.'?page=2');

        self::assertResponseIsSuccessful();
        $liens = $crawler->filter('.lang-switch a')->each(static fn ($a): string => (string) $a->attr('href'));
        self::assertSame(['/piano/'.$id.'?page=2', '/en/piano/'.$id.'?page=2', '/ja/piano/'.$id.'?page=2'], $liens);

        $alternatives = $crawler->filter('link[rel="alternate"]')->each(static fn ($l): array => [$l->attr('hreflang'), $l->attr('href')]);
        self::assertSame(['fr', 'en', 'ja', 'x-default'], array_column($alternatives, 0));
        self::assertSame('http://localhost/piano/'.$id.'?page=2', $alternatives[0][1]);
        self::assertSame($alternatives[0][1], $alternatives[3][1]);
    }

    #[Test]
    public function lesPagesPriveesNAnnoncentPasDeHreflang(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en/connexion');

        self::assertResponseIsSuccessful();
        self::assertCount(4, $crawler->filter('link[rel="alternate"]'), 'La connexion est publique.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function chemins404(): iterable
    {
        yield 'japonais' => ['/ja/inconnu', 'ja'];
        yield 'anglais' => ['/en/panier/inconnu', 'en'];
        yield 'français' => ['/inconnu', 'fr'];
        yield 'préfixe seul à la fin' => ['/enigme', 'fr'];
    }

    #[Test]
    #[DataProvider('chemins404')]
    public function uneErreur404DeduitLaLangueDuPrefixe(string $chemin, string $attendu): void
    {
        // En environnement de test (debug), la page d'erreur de Symfony remplace nos gabarits : on vérifie
        // donc l'écouteur directement (la route n'a pas été trouvée, donc aucune locale n'a été posée).
        $requete = Request::create($chemin);
        $requete->setDefaultLocale('fr');
        $evenement = new ExceptionEvent(static::bootKernel(), $requete, HttpKernelInterface::MAIN_REQUEST, new NotFoundHttpException());

        (new LocaleDesErreursSubscriber())->onException($evenement);

        self::assertSame($attendu, $requete->getLocale());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function zonesProtegees(): iterable
    {
        foreach (['', '/en', '/ja'] as $prefixe) {
            foreach (['/compte', '/compte/commandes', '/commande', '/paiement/018f0000-0000-7000-8000-000000000000'] as $chemin) {
                yield $prefixe.$chemin => [$prefixe.$chemin, $prefixe];
            }
        }
    }

    #[Test]
    #[DataProvider('zonesProtegees')]
    public function lesZonesProtegeesRedirigentVersLaConnexionDeLaMemeLangue(string $url, string $prefixe): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseRedirects($prefixe.'/connexion', null, 'Un anonyme doit être renvoyé à la connexion de sa langue.');
    }

    #[Test]
    public function leRapportCspEtLeBackOfficeRestentSansPrefixe(): void
    {
        $client = static::createClient();

        $client->request('POST', '/csp-rapport', server: ['CONTENT_TYPE' => 'application/csp-report'], content: '{}');
        self::assertNotSame(404, $client->getResponse()->getStatusCode());

        $client->request('POST', '/en/csp-rapport');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion');

        $client->request('GET', '/en/admin');
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function unVisiteurNeDemarrePasDeSessionSousLesPrefixes(): void
    {
        $client = static::createClient();
        foreach (['/en/', '/ja/', '/en/panier'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertNull($client->getResponse()->headers->getCookies()[0] ?? null, 'Aucun cookie de session pour '.$url);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function prefixes(): iterable
    {
        yield 'fr' => [''];
        yield 'en' => ['/en'];
        yield 'ja' => ['/ja'];
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function leLimiteurDeValidationDeCommandeSAppliqueSousChaqueLangue(string $prefixe): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['email' => self::emailUnique()]));

        for ($i = 1; $i <= 10; ++$i) {
            $client->request('POST', $prefixe.'/commande/valider', ['_token' => 'faux', 'empreinte' => 'faux']);
            self::assertNotSame(429, $client->getResponse()->getStatusCode());
        }
        $client->request('POST', $prefixe.'/commande/valider', ['_token' => 'faux', 'empreinte' => 'faux']);

        self::assertResponseStatusCodeSame(429, 'Le limiteur de la démo doit s\'appliquer sous chaque préfixe de langue.');
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function lesComposantsLiveSontServisSousLePrefixeDeLaLangue(string $prefixe): void
    {
        $client = static::createClient();
        $client->request('GET', $prefixe.'/panier');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('data-live-url-value="'.$prefixe.'/_components/', (string) $client->getResponse()->getContent());
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function laConnexionEtLaDeconnexionFonctionnentSousChaqueLangue(string $prefixe): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        $crawler = $client->request('GET', $prefixe.'/connexion');
        $client->submit($crawler->selectButton(['/en' => 'Log in', '/ja' => 'ログイン'][$prefixe] ?? 'Se connecter')->form(['_username' => $email, '_password' => 'password']));
        self::assertResponseRedirects($prefixe.'/compte');

        $crawler = $client->followRedirect();
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form.nav-form')->form());
        self::assertResponseRedirects('' === $prefixe ? '/' : $prefixe.'/');
    }
}
