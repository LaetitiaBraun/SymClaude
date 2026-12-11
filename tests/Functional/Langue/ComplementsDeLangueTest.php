<?php

declare(strict_types=1);

namespace App\Tests\Functional\Langue;

use App\Entity\User;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\Security\AideAuthentification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Compléments du socle de langue (ADR 0010, lot 1) : gabarits d'erreur sans debug, limiteurs de paiement,
 * contrôle d'accès avec « se souvenir de moi », chemins voisins, français pur, hreflang privé, action Live.
 */
final class ComplementsDeLangueTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    private const UUID_ABSENT = '018f0000-0000-7000-8000-000000000000';

    /**
     * @return iterable<string, array{string}>
     */
    public static function prefixesAutres(): iterable
    {
        yield 'en' => ['/en'];
        yield 'ja' => ['/ja'];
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

    private static function codeDe(string $prefixe): string
    {
        return '' === $prefixe ? 'fr' : ltrim($prefixe, '/');
    }

    /**
     * Se connecte avec « se souvenir de moi », puis supprime la session : seul le cookie REMEMBERME reste.
     */
    private function seulementRememberMe(KernelBrowser $client, User $cliente): void
    {
        self::soumettreConnexion($client, (string) $cliente->getEmail(), UserFactory::DEV_PASSWORD, true);
        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'));
        foreach ($client->getCookieJar()->all() as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                $client->getCookieJar()->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }
    }

    // 1. Gabarits d'erreur, sans debug

    #[Test]
    #[DataProvider('prefixes')]
    public function laPage404DeNosGabaritsEstDansLaLangueDuPrefixeSansDebug(string $prefixe): void
    {
        $client = static::createClient(['debug' => false]);
        self::assertFalse(static::getContainer()->getParameter('kernel.debug'));

        $crawler = $client->request('GET', $prefixe.'/page-qui-n-existe-pas');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(self::codeDe($prefixe), $crawler->filter('html')->attr('lang'), 'La page 404 doit porter la langue du préfixe.');
        self::assertSelectorExists('.lang-switch');
        self::assertSelectorTextContains('h1', ['/en' => 'Page not found', '/ja' => 'ページが見つかりません'][$prefixe] ?? 'Page introuvable', 'Gabarit error404 de l\'application attendu.');
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function laPage429DeNosGabaritsEstDansLaLangueDuPrefixeSansDebug(string $prefixe): void
    {
        $client = static::createClient(['debug' => false]);
        $client->loginUser(UserFactory::createOne(['email' => self::emailUnique()]));

        for ($i = 1; $i <= 11; ++$i) {
            $crawler = $client->request('POST', $prefixe.'/commande/valider', ['_token' => 'faux', 'empreinte' => 'faux']);
        }

        self::assertResponseStatusCodeSame(429);
        self::assertSame(self::codeDe($prefixe), $crawler->filter('html')->attr('lang'));
        self::assertSelectorTextContains('h1', ['/en' => 'Too many requests', '/ja' => 'リクエストが多すぎます'][$prefixe] ?? 'Trop de requêtes');
    }

    // 2. Limiteurs de paiement

    #[Test]
    #[DataProvider('prefixes')]
    public function leLimiteurDePaiementSAppliqueSousChaqueLangue(string $prefixe): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['email' => self::emailUnique()]));

        foreach (['succes', 'echec', 'abandon'] as $rang => $action) {
            // 20 requêtes par heure, réparties sur les trois routes de paiement (limiteur partagé).
            for ($i = 0; $i < (0 === $rang ? 8 : 6); ++$i) {
                $client->request('POST', \sprintf('%s/paiement/%s/%s', $prefixe, self::UUID_ABSENT, $action), ['_token' => 'faux']);
                self::assertNotSame(429, $client->getResponse()->getStatusCode(), 'Sous la limite : pas de 429.');
            }
        }
        $client->request('POST', $prefixe.'/paiement/'.self::UUID_ABSENT.'/echec', ['_token' => 'faux']);

        self::assertResponseStatusCodeSame(429, 'Le limiteur de paiement doit s\'appliquer sous chaque préfixe.');
    }

    // 3. Contrôle d'accès

    #[Test]
    #[DataProvider('prefixesAutres')]
    public function unCookieRememberMeSeulEstRenvoyeVersLaConnexionDeSaLangue(string $prefixe): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 3]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $id = $commande->getId()->toRfc4122();
        $this->seulementRememberMe($client, $cliente);

        $client->request('GET', $prefixe.'/commande');
        self::assertResponseRedirects($prefixe.'/connexion', null, 'Remember-me seul : reconnexion exigée sur /commande.');

        $client->request('GET', $prefixe.'/paiement/'.$id);
        self::assertResponseRedirects($prefixe.'/connexion', null, 'Remember-me seul : reconnexion exigée sur /paiement.');

        $client->request('POST', $prefixe.'/paiement/'.$id.'/succes', ['_token' => 'x']);
        self::assertResponseRedirects($prefixe.'/connexion');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function cheminsVoisins(): iterable
    {
        foreach (['/en/compte-x', '/encompte', '/xx/compte', '/en/en/compte', '/EN/compte', '/en//compte', '/jacompte', '/ja/commande-x', '/enpaiement/x'] as $chemin) {
            yield $chemin => [$chemin];
        }
    }

    #[Test]
    #[DataProvider('cheminsVoisins')]
    public function unCheminVoisinNeContourneAucuneRegleEtNeDonneJamaisAccesAUnAnonyme(string $chemin): void
    {
        $client = static::createClient();

        $client->request('GET', $chemin);

        $statut = $client->getResponse()->getStatusCode();
        self::assertContains($statut, [301, 302, 404], 'Un chemin voisin doit être inconnu (404) ou protégé (redirection) : jamais 200.');
        if (\in_array($statut, [301, 302], true)) {
            self::assertStringContainsString('connexion', (string) $client->getResponse()->headers->get('Location'));
        }
    }

    // 4. Français pur et hreflang privé

    #[Test]
    public function laPageDAccueilFrancaiseNeContientQueLeSelecteurCommeAutreLangue(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['category' => CategoryFactory::createOne()]);
        $crawler = $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        $crawler->filter('.lang-switch')->each(static function ($noeud): void {
            $noeud->getNode(0)?->parentNode?->removeChild($noeud->getNode(0));
        });
        $texte = $crawler->filter('body')->text();

        self::assertDoesNotMatchRegularExpression('/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}]/u', $texte, 'Aucun caractère japonais hors du sélecteur.');
        foreach (['Add to basket', 'Basket', 'Log in', 'Sign up', 'Legal notice', 'Privacy policy'] as $anglais) {
            self::assertStringNotContainsString($anglais, $texte, 'Texte anglais inattendu : '.$anglais);
        }
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function lesPagesPriveesSansHreflangSousChaqueLangue(string $prefixe): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 3]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $client->loginUser($cliente);

        foreach (['/compte', '/compte/commandes', '/compte/commandes/'.$commande->getId()->toRfc4122(), '/paiement/'.$commande->getId()->toRfc4122()] as $chemin) {
            $client->request('GET', $prefixe.$chemin);
            self::assertResponseIsSuccessful($prefixe.$chemin);
            self::assertSelectorNotExists('link[rel="alternate"]', 'Pas de hreflang sur '.$prefixe.$chemin);
        }
    }

    // 5. Action Live sous préfixe

    #[Test]
    #[DataProvider('prefixesAutres')]
    public function uneActionLiveSousPrefixeAjouteAuPanierEtNeDemarreAucuneSessionAvant(string $prefixe): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 3, 'category' => CategoryFactory::createOne()]);
        $nomSession = static::getContainer()->get('session.factory')->createSession()->getName();

        $crawler = $client->request('GET', $prefixe.'/piano/'.$produit->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertNull($client->getCookieJar()->get($nomSession), 'Aucune session avant l\'ajout.');

        $composant = $crawler->filter('.add-to-cart')->first();
        $url = (string) $composant->attr('data-live-url-value');
        self::assertStringStartsWith($prefixe.'/_components/AddToCartButtonComponent', $url);
        $corps = json_encode([
            'props' => json_decode((string) $composant->attr('data-live-props-value'), true),
            'updated' => new \stdClass(),
        ], \JSON_THROW_ON_ERROR);

        $client->request('POST', $url.'/add', ['data' => $corps], server: [
            'HTTP_ACCEPT' => 'application/vnd.live-component+html',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.add-to-cart__ok', 'Le message de succès doit être rendu.');

        $client->request('GET', $prefixe.'/panier');
        self::assertCount(1, $client->getCrawler()->filter('.cart-line'), 'Le piano doit être dans le panier.');
    }
}
