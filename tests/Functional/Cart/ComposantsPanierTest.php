<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cart;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Twig\Components\AddToCartButtonComponent;
use App\Twig\Components\CartCounterComponent;
use App\Twig\Components\CartLiveComponent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(AddToCartButtonComponent::class)]
#[CoversClass(CartLiveComponent::class)]
#[CoversClass(CartCounterComponent::class)]
final class ComposantsPanierTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private const ESPACE_FINE = "\u{202F}";
    private const ESPACE_INSECABLE = "\u{00A0}";

    private static function prix(string $montant): string
    {
        return str_replace([' '], [self::ESPACE_FINE], $montant).self::ESPACE_INSECABLE.'€';
    }

    private function ajouter(KernelBrowser $client, Product $produit, int $fois = 1): void
    {
        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        for ($i = 0; $i < $fois; ++$i) {
            $bouton->call('add');
        }
    }

    private function html(\Symfony\UX\LiveComponent\Test\TestLiveComponent $composant): Crawler
    {
        return new Crawler($composant->render()->toString());
    }

    // ---------- AddToCartButtonComponent ----------

    #[Test]
    public function ajouterAuPanierAfficheLaConfirmationEtEmetLEvenement(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 3]);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->call('add');

        self::assertStringContainsString('Ajouté au panier', $bouton->render()->toString(), 'La confirmation doit s\'afficher.');
        self::assertStringContainsString('Voir le panier', $bouton->render()->toString(), 'Un lien vers le panier doit être proposé.');
        $this->assertComponentEmitEvent($bouton, 'panier:modifie');
    }

    #[Test]
    public function unProduitEnRuptureAfficheUnBoutonDesactiveEtUnTexteExplicite(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 0]);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $html = $this->html($bouton);

        self::assertCount(1, $html->filter('button[disabled]'), 'Le bouton doit être désactivé.');
        self::assertStringContainsString('en rupture de stock', $html->filter('.add-to-cart__note')->text(), 'Un texte explicite doit accompagner le bouton.');
    }

    #[Test]
    public function ajouterUnProduitEnRuptureViaLActionAfficheLErreurSansEvenement(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 0]);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->call('add');

        self::assertStringContainsString('pas disponible', $bouton->render()->toString(), 'Le message de la PanierException doit s\'afficher.');
        self::assertCount(1, $this->html($bouton)->filter('.add-to-cart__error'));
        $this->assertComponentNotEmitEvent($bouton, 'panier:modifie');
    }

    #[Test]
    public function quandLePlafondEstAtteintUnMessageEstAfficheSansEvenement(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 1]);

        $bouton = $this->createLiveComponent('AddToCartButtonComponent', ['product' => $produit], $client);
        $bouton->call('add');
        $bouton->call('add');

        self::assertStringContainsString('quantité maximale de ce piano', $bouton->render()->toString(), 'Le plafond atteint doit être signalé.');
        self::assertStringNotContainsString('Ajouté au panier', $bouton->render()->toString());
        $this->assertComponentNotEmitEvent($bouton, 'panier:modifie');
    }

    // ---------- CartLiveComponent ----------

    #[Test]
    public function lePanierVideAfficheLEtatVide(): void
    {
        $client = static::createClient();

        $html = $this->html($this->createLiveComponent('CartLiveComponent', [], $client));

        self::assertStringContainsString('Votre panier est vide.', $html->text());
        self::assertCount(1, $html->filter('a[href="/"]'), 'Un lien vers le catalogue doit être proposé.');
        self::assertCount(0, $html->filter('.cart__subtotal'));
    }

    #[Test]
    public function incrementAugmenteLaQuantiteJusquAuStock(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 2, 'priceInCents' => 1_890_000]);
        $this->ajouter($client, $produit);
        $id = $produit->getId()->toRfc4122();

        $panier = $this->createLiveComponent('CartLiveComponent', [], $client);
        $panier->call('increment', ['id' => $id]);
        self::assertSame('2', trim($this->html($panier)->filter('.cart-line__count')->text()), 'La quantité doit passer à 2.');
        self::assertCount(1, $this->html($panier)->filter('button[data-live-action-param="increment"][disabled]'), 'Le bouton + doit être désactivé au plafond.');

        $panier->call('increment', ['id' => $id]);
        self::assertSame('2', trim($this->html($panier)->filter('.cart-line__count')->text()), 'La quantité ne doit pas dépasser le stock.');
        $this->assertComponentEmitEvent($panier, 'panier:modifie');
    }

    #[Test]
    public function decrementABaisseLaQuantiteEtALaFinLaLigneDisparait(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->ajouter($client, $produit, 2);
        $id = $produit->getId()->toRfc4122();

        $panier = $this->createLiveComponent('CartLiveComponent', [], $client);
        $panier->call('decrement', ['id' => $id]);
        self::assertSame('1', trim($this->html($panier)->filter('.cart-line__count')->text()));

        $panier->call('decrement', ['id' => $id]);
        self::assertCount(0, $this->html($panier)->filter('.cart-line'), 'À 0, la ligne doit disparaître.');
        self::assertStringContainsString('Votre panier est vide.', $panier->render()->toString());
    }

    #[Test]
    public function removeRetireLaLigne(): void
    {
        $client = static::createClient();
        $a = ProductFactory::createOne(['stock' => 5]);
        $b = ProductFactory::createOne(['stock' => 5]);
        $this->ajouter($client, $a);
        $this->ajouter($client, $b);

        $panier = $this->createLiveComponent('CartLiveComponent', [], $client);
        $panier->call('remove', ['id' => $a->getId()->toRfc4122()]);

        self::assertCount(1, $this->html($panier)->filter('.cart-line'), 'Une seule ligne doit rester.');
        self::assertStringNotContainsString((string) $a->getName(), $panier->render()->toString());
        $this->assertComponentEmitEvent($panier, 'panier:modifie');
    }

    #[Test]
    public function leSousTotalEstFormateAvecLeFiltrePrix(): void
    {
        $client = static::createClient();
        $a = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_890_000]);
        $b = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 5_490_000]);
        $this->ajouter($client, $a);
        $this->ajouter($client, $b, 2);

        $html = $this->html($this->createLiveComponent('CartLiveComponent', [], $client));

        self::assertSame(self::prix('128 700,00'), trim($html->filter('.cart__subtotal .price')->text()), 'Sous-total : 12 870 000 centimes = 128 700,00 €.');
        self::assertCount(2, $html->filter('.cart-line'));
    }

    // ---------- CartCounterComponent ----------

    #[Test]
    public function leCompteurAfficheLeBonNombreDArticles(): void
    {
        $client = static::createClient();
        $a = ProductFactory::createOne(['stock' => 5]);
        $b = ProductFactory::createOne(['stock' => 5]);

        $vide = $this->html($this->createLiveComponent('CartCounterComponent', [], $client));
        self::assertStringContainsString('(0', $vide->filter('.nav-cart__count')->text(), 'Panier vide : compteur à 0.');

        $this->ajouter($client, $a, 2);
        $this->ajouter($client, $b);

        $compteur = $this->html($this->createLiveComponent('CartCounterComponent', [], $client));
        self::assertMatchesRegularExpression('/^\(3\b/', trim($compteur->filter('.nav-cart__count')->text()), 'Trois articles au total.');
        self::assertStringContainsString('articles', $compteur->filter('.nav-cart__count')->text(), 'Pluriel pour 3 articles.');
    }
}
