<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commande;

use App\Controller\CheckoutController;
use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\Security\AideAuthentification;
use App\Twig\PriceExtension;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Translation\Translator;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(CheckoutController::class)]
final class PassageDeCommandeTest extends WebTestCase
{
    use AideAuthentification;
    use AidePanier;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    #[Test]
    public function unAnonymeEstRedirigeVersLaConnexionPourLeRecapitulatif(): void
    {
        $client = static::createClient();

        $client->request('GET', '/commande');

        self::assertResponseRedirects('/connexion', 302, 'Un anonyme doit être renvoyé vers la connexion.');
    }

    #[Test]
    public function unAnonymeEstRedirigeVersLaConnexionPourLaValidation(): void
    {
        $client = static::createClient();

        $client->request('POST', '/commande/valider', ['_token' => 'x', 'empreinte' => str_repeat('a', 64)]);

        self::assertResponseRedirects('/connexion', 302);
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée par un anonyme.');
    }

    #[Test]
    public function unPanierVideRedirigeVersLePanierEn303(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/commande');

        self::assertResponseRedirects('/panier', 303, 'Panier vide : redirection 303 vers /panier.');
    }

    #[Test]
    public function leRecapitulatifAfficheLesLignesLeTotalEtLeBoutonDeValidation(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $produit = ProductFactory::createOne(['name' => 'Piano Valdorne Concert', 'priceInCents' => 1_650_000, 'stock' => 3]);
        $this->remplirPanier($client, $produit, 2);

        $crawler = $client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.order-line__name', 'Piano Valdorne Concert');
        self::assertSelectorTextContains('.cart__subtotal', (new PriceExtension(new Translator('fr')))->formatPrice(3_300_000), 'Le total doit être 2 × 16 500,00 €.');
        self::assertCount(1, $crawler->filter('form.checkout-form button[type="submit"]'), 'Le bouton de validation doit être présent.');
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $crawler->filter('input[name="empreinte"]')->attr('value'), 'Empreinte attendue dans le formulaire.');
    }

    #[Test]
    public function uneAdresseNonConfirmeeNAffichePasLeBoutonDeValidation(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->unverified()->create());
        $this->remplirPanier($client, ProductFactory::createOne(['stock' => 3]));

        $crawler = $client->request('GET', '/commande');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('form.checkout-form'), 'Aucun formulaire de validation pour une adresse non confirmée.');
        self::assertSelectorTextContains('.notice', 'confirmer votre adresse email');
    }

    #[Test]
    public function lePostEstRefuseSiLAdresseNEstPlusConfirmee(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $this->remplirPanier($client, ProductFactory::createOne(['stock' => 3]));
        $formulaire = $client->request('GET', '/commande')->filter('form.checkout-form');
        $donnees = [
            '_token' => $formulaire->filter('input[name="_token"]')->attr('value'),
            'empreinte' => $formulaire->filter('input[name="empreinte"]')->attr('value'),
        ];
        // Jeton CSRF et empreinte valides, mais l'adresse n'est plus confirmée au moment du POST.
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE app_user SET is_verified = 0');

        $client->request('POST', '/commande/valider', $donnees);

        self::assertResponseRedirects('/commande', 303, "Le POST d'une adresse non confirmée doit être refusé.");
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
    }

    #[Test]
    public function getSurValiderRepond405(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/commande/valider');

        self::assertResponseStatusCodeSame(405, 'Seul POST est autorisé sur /commande/valider.');
    }

    #[Test]
    public function unJetonCsrfInvalideNeCreeAucuneCommande(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $this->remplirPanier($client, ProductFactory::createOne(['stock' => 3]));
        $empreinte = $client->request('GET', '/commande')->filter('input[name="empreinte"]')->attr('value');

        $client->request('POST', '/commande/valider', ['_token' => 'jeton-invalide', 'empreinte' => $empreinte]);

        self::assertResponseRedirects('/commande', 303);
        self::assertSame(0, $this->nombreDeCommandes(), 'Un CSRF invalide ne doit créer aucune commande.');
        self::assertStringStartsWith('(1', $this->compteurDuPanier($client), 'Le panier doit rester intact.');
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function jetonsAbsentsOuVides(): iterable
    {
        yield 'absent' => [[]];
        yield 'vide' => [['_token' => '']];
    }

    /**
     * Un jeton absent ou vide est traité comme un jeton faux : flash d'erreur et 303, jamais 422 ni 400.
     *
     * @param array<string, string> $champs
     */
    #[Test]
    #[DataProvider('jetonsAbsentsOuVides')]
    public function unJetonCsrfAbsentOuVideAfficheUneErreurSansCreerDeCommande(array $champs): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $this->remplirPanier($client, ProductFactory::createOne(['stock' => 3]));
        $empreinte = $client->request('GET', '/commande')->filter('input[name="empreinte"]')->attr('value');

        $client->request('POST', '/commande/valider', $champs + ['empreinte' => $empreinte]);

        self::assertResponseRedirects('/commande', 303);
        self::assertCount(1, $client->followRedirect()->filter('.flash--error'), 'Un flash d\'erreur est affiché.');
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
    }

    #[Test]
    public function uneValidationReussieCreeLaCommandeVideLePanierEtRedirigeVersLePaiement(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $client->loginUser($cliente);
        $this->remplirPanier($client, ProductFactory::createOne(['priceInCents' => 1_650_000, 'stock' => 3]), 2);
        $formulaire = $client->request('GET', '/commande')->filter('form.checkout-form');

        $client->request('POST', '/commande/valider', [
            '_token' => $formulaire->filter('input[name="_token"]')->attr('value'),
            'empreinte' => $formulaire->filter('input[name="empreinte"]')->attr('value'),
        ]);

        $commandes = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findAll();
        self::assertCount(1, $commandes, 'Une commande doit exister en base.');
        self::assertSame(OrderStatus::PendingPayment, $commandes[0]->getStatus());
        self::assertSame(3_300_000, $commandes[0]->getTotalInCents());
        self::assertResponseRedirects('/paiement/'.$commandes[0]->getId()->toRfc4122(), 303, 'Succès : redirection 303 vers la page de paiement.');
        self::assertStringStartsWith('(0', $this->compteurDuPanier($client), 'Le compteur du panier doit être à 0.');
    }

    #[Test]
    public function uneSecondeSoumissionNeCreePasDeDeuxiemeCommande(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $this->remplirPanier($client, ProductFactory::createOne(['stock' => 3]));
        $formulaire = $client->request('GET', '/commande')->filter('form.checkout-form');
        $donnees = [
            '_token' => $formulaire->filter('input[name="_token"]')->attr('value'),
            'empreinte' => $formulaire->filter('input[name="empreinte"]')->attr('value'),
        ];

        $client->request('POST', '/commande/valider', $donnees);
        $client->request('POST', '/commande/valider', $donnees);

        self::assertResponseRedirects('/compte/commandes', 303, 'La seconde soumission renvoie vers l\'historique.');
        self::assertSame(1, $this->nombreDeCommandes(), 'Une seule commande doit exister.');
    }

    #[Test]
    public function unePageDeRecapitulatifPerimeeRefuseLaCommande(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $produit = ProductFactory::createOne(['priceInCents' => 1_650_000, 'stock' => 3]);
        $this->remplirPanier($client, $produit);
        $formulaire = $client->request('GET', '/commande')->filter('form.checkout-form');
        $donnees = [
            '_token' => $formulaire->filter('input[name="_token"]')->attr('value'),
            'empreinte' => $formulaire->filter('input[name="empreinte"]')->attr('value'),
        ];

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('UPDATE product SET price_in_cents = price_in_cents + 1');
        $em->clear();

        $client->request('POST', '/commande/valider', $donnees);

        self::assertResponseRedirects('/commande', 303);
        self::assertSame(0, $this->nombreDeCommandes(), 'Un prix modifié depuis l\'affichage doit refuser la commande.');
    }
}
