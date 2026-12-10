<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cart;

use App\Controller\CartController;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\Security\AideAuthentification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(CartController::class)]
final class PanierFonctionnelTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    #[Test]
    public function lePanierVideRepond200AvecLeMessageEtUnLienVersLeCatalogue(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/panier');

        self::assertResponseIsSuccessful('/panier doit répondre 200.');
        self::assertSelectorTextContains('.cart__empty', 'Votre panier est vide.');
        self::assertCount(1, $crawler->filter('.cart a[href="/"]'), 'Un lien vers le catalogue doit être présent.');
    }

    #[Test]
    public function laFicheDUnPianoEnRuptureAfficheLeBoutonDesactive(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 0]);

        $client->request('GET', '/piano/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.add-to-cart button[disabled]', 'Le bouton doit être désactivé pour un piano en rupture.');
        self::assertSelectorNotExists('.add-to-cart button[data-live-action-param="add"]:not([disabled])', 'Aucun bouton actif ne doit exister.');
    }

    #[Test]
    public function laFicheDUnPianoEnStockAfficheLeBoutonActif(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 2]);

        $client->request('GET', '/piano/'.$produit->getId()->toRfc4122());

        self::assertSelectorExists('.add-to-cart button[data-live-action-param="add"]:not([disabled])');
    }

    /**
     * Choix : l'ajout passe par une vraie LiveAction (requête POST du composant AddToCartButtonComponent)
     * avec le même client, donc par le vrai mécanisme de session et de cookie ; puis connexion par le
     * vrai formulaire. On évite ainsi d'écrire en session à la main, ce qui masquerait une perte du panier
     * à la migration de session faite par le firewall.
     */
    #[Test]
    public function lePanierSurvitALaConnexion(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);
        $produit = ProductFactory::createOne(['stock' => 3, 'name' => 'Piano Valdorne Concert']);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->call('add');
        self::assertStringContainsString('Ajouté au panier', $bouton->render()->toString());

        self::soumettreConnexion($client, $email, UserFactory::DEV_PASSWORD);
        self::assertResponseRedirects('/compte');
        self::assertTrue(self::estAuthentifie($client), 'La connexion doit avoir réussi.');

        $crawler = $client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.cart-line'), 'Le panier doit contenir le piano après la connexion.');
        self::assertStringContainsString('Piano Valdorne Concert', $crawler->filter('.cart-line__name')->text());
    }

    #[Test]
    public function laPageDAccueilSansCookieNePosePasDeCookieDeSession(): void
    {
        $client = static::createClient();
        ProductFactory::createOne();

        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        $nomSession = static::getContainer()->get('session.factory')->createSession()->getName();
        foreach ($client->getResponse()->headers->getCookies() as $cookie) {
            self::assertNotSame($nomSession, $cookie->getName(), 'Aucun cookie de session ne doit être posé sur la page d\'accueil.');
        }
        self::assertNull($client->getCookieJar()->get($nomSession), 'Le client ne doit détenir aucun cookie de session.');
    }

    #[Test]
    public function lAffichageDuPanierVideNePoseAucunCookieDeSession(): void
    {
        $client = static::createClient();

        $client->request('GET', '/panier');

        $nomSession = static::getContainer()->get('session.factory')->createSession()->getName();
        self::assertNull($client->getCookieJar()->get($nomSession), 'Consulter un panier vide ne doit pas ouvrir de session.');
    }
}
