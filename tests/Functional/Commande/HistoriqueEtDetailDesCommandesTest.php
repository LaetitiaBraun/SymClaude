<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commande;

use App\Controller\AccountOrderController;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Twig\PriceExtension;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Translation\Translator;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(AccountOrderController::class)]
final class HistoriqueEtDetailDesCommandesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    private function produit(int $prix = 1_650_000, string $nom = 'Piano Valdorne Concert'): Product
    {
        return ProductFactory::createOne(['name' => $nom, 'priceInCents' => $prix, 'stock' => 5]);
    }

    private function commande(User $cliente, Product $produit, int $quantite = 1): Order
    {
        return OrderFactory::new()->avecLignes([[$produit, $quantite]])->enAttenteDePaiement()->create(['user' => $cliente]);
    }

    #[Test]
    public function unAnonymeEstRedirigeVersLaConnexionPourLHistorique(): void
    {
        $client = static::createClient();

        $client->request('GET', '/compte/commandes');

        self::assertResponseRedirects('/connexion', 302);
    }

    #[Test]
    public function lHistoriqueNeMontreQueLesCommandesDeLaCliente(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $produit = $this->produit();
        $miennes = [$this->commande($moi, $produit), $this->commande($moi, $produit, 2)];
        $etrangere = $this->commande($autre, $produit, 3);
        $client->loginUser($moi);

        $crawler = $client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('.order-list__item'), 'Seulement les deux commandes de la cliente.');
        $html = $crawler->html();
        self::assertStringNotContainsString($etrangere->getId()->toRfc4122(), $html, "La commande d'une autre cliente ne doit pas apparaître.");
        foreach ($miennes as $commande) {
            self::assertStringContainsString($commande->getId()->toRfc4122(), $html);
        }
    }

    #[Test]
    public function lHistoriqueClasseDeLaPlusRecenteALaPlusAncienne(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $produit = $this->produit();
        $premiere = $this->commande($moi, $produit, 1);
        $deuxieme = $this->commande($moi, $produit, 2);
        $troisieme = $this->commande($moi, $produit, 3);
        $client->loginUser($moi);

        $crawler = $client->request('GET', '/compte/commandes');

        $references = $crawler->filter('.order-list__ref')->each(static fn ($noeud): string => trim($noeud->text()));
        self::assertSame(
            [$troisieme->getId()->toRfc4122(), $deuxieme->getId()->toRfc4122(), $premiere->getId()->toRfc4122()],
            $references,
            'La plus récente doit être en tête.',
        );
    }

    #[Test]
    public function lHistoriqueVideAfficheUnMessage(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart__empty', "Vous n'avez pas encore passé de commande");
        self::assertCount(0, $crawler->filter('.order-list__item'));
    }

    #[Test]
    public function lHistoriqueEstPagineParDixEtRepond404HorsBornes(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $produit = $this->produit();
        OrderFactory::new()->avecLignes([[$produit, 1]])->enAttenteDePaiement()->many(11)->create(['user' => $moi]);
        $client->loginUser($moi);

        $page1 = $client->request('GET', '/compte/commandes');
        self::assertCount(10, $page1->filter('.order-list__item'), 'Dix commandes sur la première page.');
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');

        $page2 = $client->request('GET', '/compte/commandes?page=2');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $page2->filter('.order-list__item'), 'Une commande sur la seconde page.');

        $client->request('GET', '/compte/commandes?page=3');
        self::assertResponseStatusCodeSame(404, 'Une page hors bornes doit répondre 404.');

        $client->request('GET', '/compte/commandes?page=0');
        self::assertResponseStatusCodeSame(404, 'La page 0 doit répondre 404.');
    }

    #[Test]
    public function leDetailDeSaCommandeRepond200AvecLeStatutLeTotalEtLesLignes(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $commande = $this->commande($moi, $this->produit(1_650_000, 'Piano Valdorne Concert'), 2);
        $client->loginUser($moi);

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl.details', 'En attente de paiement');
        self::assertSelectorTextContains('dl.details', $commande->getId()->toRfc4122());
        self::assertSelectorTextContains('.order-line__name', 'Piano Valdorne Concert');
        self::assertSelectorTextContains('.cart__subtotal', (new PriceExtension(new Translator('fr')))->formatPrice(3_300_000));
    }

    #[Test]
    public function leDetailAffichePourLesLignesLAncienPrixApresUneModificationDuProduit(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $produit = $this->produit(1_650_000, 'Piano Valdorne Concert');
        $commande = $this->commande($moi, $produit);
        $client->loginUser($moi);

        $produit->setName('Piano renommé');
        $produit->setPriceInCents(9_999_900);
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.order-line__name', 'Piano Valdorne Concert', 'Le nom du snapshot doit être affiché.');
        self::assertSelectorTextContains('.order-line__unit', (new PriceExtension(new Translator('fr')))->formatPrice(1_650_000), "L'ancien prix doit être affiché.");
        self::assertSelectorTextNotContains('body', 'Piano renommé', 'Le nouveau nom ne doit pas apparaître.');
    }

    #[Test]
    public function laCommandeDUneAutreClienteRepond404(): void
    {
        $client = static::createClient();
        $commande = $this->commande(UserFactory::createOne(), $this->produit());
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404, "La commande d'autrui ne doit pas être révélée (404, pas 403).");
    }

    #[Test]
    public function laCommandeDUneAutreClienteRepond404MemePourLAdministrateurSurLeFront(): void
    {
        $client = static::createClient();
        $commande = $this->commande(UserFactory::createOne(), $this->produit());
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404, "L'administrateur consulte les commandes dans le back-office, pas par les pages du compte.");
    }

    #[Test]
    public function unAnonymeEstRedirigeVersLaConnexionPourUnDetail(): void
    {
        $client = static::createClient();
        $commande = $this->commande(UserFactory::createOne(), $this->produit());

        $client->request('GET', '/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseRedirects('/connexion', 302);
    }

    #[Test]
    public function unIdentifiantInvalideOuInconnuRepond404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/compte/commandes/pas-un-uuid');
        self::assertResponseStatusCodeSame(404, 'Un identifiant qui n\'est pas un UUID doit répondre 404.');

        $client->request('GET', '/compte/commandes/0192f0b4-8e5a-7c3a-b5d1-5f0a6d1c2e3f');
        self::assertResponseStatusCodeSame(404, 'Un UUID inconnu doit répondre 404.');
    }

    #[Test]
    public function monCompteAfficheLesCinqDernieresCommandesEtUnLienVersLaListe(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        OrderFactory::new()->avecLignes([[$this->produit(), 1]])->enAttenteDePaiement()->many(6)->create(['user' => $moi]);
        $client->loginUser($moi);

        $crawler = $client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertCount(5, $crawler->filter('.order-list__item'), 'Cinq commandes au plus dans « Mon compte ».');
        self::assertCount(1, $crawler->filter('main a[href="/compte/commandes"]'), 'Un lien vers la liste complète est attendu.');
    }

    #[Test]
    public function monCompteSansCommandeAfficheUnMessage(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', "Vous n'avez pas encore passé de commande.");
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function datesParLangue(): iterable
    {
        yield 'fr' => ['', '19 déc. 2026', '19 déc. 2026'];
        yield 'en' => ['/en', '19 Dec 2026', 'Dec 19, 2026'];
        yield 'ja' => ['/ja', '2026/12/19', '2026/12/19'];
    }

    #[Test]
    #[DataProvider('datesParLangue')]
    public function laDateDeLaCommandeSuitLeFormatDeLaLangue(string $prefixe, string $attendue, string $interdite): void
    {
        $client = static::createClient();
        Clock::set(new MockClock('2026-12-19 14:05:00 UTC'));
        $moi = UserFactory::createOne();
        $commande = $this->commande($moi, $this->produit());
        $client->loginUser($moi);

        $crawler = $client->request('GET', $prefixe.'/compte/commandes');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($attendue, $crawler->filter('.order-list__date')->text());
        if ('/en' === $prefixe) {
            self::assertStringNotContainsString($interdite, $crawler->html(), 'Pas de format américain.');
        }

        $client->request('GET', $prefixe.'/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($attendue, $client->getCrawler()->filter('h1')->text());
    }
}
