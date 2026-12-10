<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Cart\CartLine;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\CommandeException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Service\QuotaDemoService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Passage du panier à la commande (ADR 0006 § 2), sur la base `app_test`.
 * La session est une vraie Session sur MockArraySessionStorage ; un nouveau CartService est construit
 * à chaque « requête » (le service met ses lignes en cache pendant sa durée de vie).
 */
#[CoversClass(CheckoutService::class)]
final class CheckoutServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private RequestStack $requestStack;
    private Session $session;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $this->session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($this->session);
        $requete->cookies->set($this->session->getName(), 'abc');
        $this->requestStack = new RequestStack();
        $this->requestStack->push($requete);
    }

    private function panier(): CartService
    {
        return new CartService($this->requestStack, self::getContainer()->get(ProductRepository::class));
    }

    private function service(CartService $panier): CheckoutService
    {
        return new CheckoutService($panier, self::getContainer()->get(QuotaDemoService::class), $this->em, self::getContainer()->get('state_machine.order_process'), self::getContainer()->get('translator'));
    }

    private function nombreDeCommandes(): int
    {
        return $this->em->getRepository(Order::class)->count([]);
    }

    /**
     * Refuse la commande et vérifie qu'aucune commande n'existe en base.
     */
    private function assertCommandeRefusee(CheckoutService $service, User $cliente, string $empreinte, string $messageAttendu): void
    {
        try {
            $service->passerCommande($cliente, $empreinte);
            self::fail('CommandeException attendue.');
        } catch (CommandeException $e) {
            self::assertStringContainsString($messageAttendu, $e->getMessage(), 'Message de refus inattendu.');
        }
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit exister en base après un refus.');
        self::assertSame(0, $this->em->getRepository(OrderItem::class)->count([]), 'Aucune ligne de commande ne doit exister en base.');
    }

    #[Test]
    public function leCheminNominalCreeUneCommandeEnAttenteDePaiementSansToucherAuStock(): void
    {
        $cliente = UserFactory::createOne();
        $a = ProductFactory::createOne(['name' => 'Piano Valdorne A', 'priceInCents' => 1_650_000, 'stock' => 3]);
        $b = ProductFactory::createOne(['name' => 'Piano Kerlouan B', 'priceInCents' => 2_790_001, 'stock' => 2]);
        $panier = $this->panier();
        $panier->add($a, 2);
        $panier->add($b, 1);

        $commande = $this->service($panier)->passerCommande($cliente, $panier->getEmpreinte());

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus(), 'La commande doit être en attente de paiement.');
        self::assertSame(2 * 1_650_000 + 2_790_001, $commande->getTotalInCents(), 'Total exact en centimes entiers.');
        self::assertCount(2, $commande->getItems(), 'Deux lignes attendues.');
        $lignes = [];
        foreach ($commande->getItems() as $ligne) {
            $lignes[$ligne->getProductName()] = [$ligne->getQuantity(), $ligne->getUnitPriceInCents()];
        }
        self::assertSame(['Piano Valdorne A' => [2, 1_650_000], 'Piano Kerlouan B' => [1, 2_790_001]], $lignes, 'Snapshot des lignes.');
        self::assertSame(1, $this->nombreDeCommandes(), 'Une seule commande en base.');
        self::assertNull($this->session->get('panier'), 'Le panier doit être vidé après la commande.');

        $this->em->clear();
        self::assertSame(3, $this->em->find(Product::class, $a->getId())->getStock(), 'Le stock ne doit pas être décrémenté à la commande (ADR 0006).');
        self::assertSame(2, $this->em->find(Product::class, $b->getId())->getStock(), 'Le stock ne doit pas être décrémenté à la commande (ADR 0006).');
    }

    #[Test]
    public function uneAdresseNonConfirmeeBloqueLaCommandeEtGardeLePanier(): void
    {
        $cliente = UserFactory::new()->unverified()->create();
        $produit = ProductFactory::createOne(['stock' => 3]);
        $panier = $this->panier();
        $panier->add($produit, 2);
        $avant = $this->session->get('panier');

        $this->assertCommandeRefusee($this->service($panier), $cliente, $panier->getEmpreinte(), 'confirmer votre adresse email');

        self::assertSame($avant, $this->session->get('panier'), 'Le panier doit rester intact.');
    }

    #[Test]
    public function unPanierVideEstRefuse(): void
    {
        $cliente = UserFactory::createOne();
        $panier = $this->panier();

        $this->assertCommandeRefusee($this->service($panier), $cliente, $panier->getEmpreinte(), 'panier est vide');
    }

    #[Test]
    public function uneEmpreintePerimeeApresUnChangementDePrixEstRefusee(): void
    {
        $cliente = UserFactory::createOne();
        $produit = ProductFactory::createOne(['priceInCents' => 1_650_000, 'stock' => 3]);
        $panier = $this->panier();
        $panier->add($produit, 1);
        $empreinteAffichee = $panier->getEmpreinte();
        $avant = $this->session->get('panier');

        $produit->setPriceInCents(1_650_001);
        $this->em->flush();

        $this->assertCommandeRefusee($this->service($this->panier()), $cliente, $empreinteAffichee, 'panier a changé');
        self::assertSame($avant, $this->session->get('panier'), 'Le panier doit rester intact.');
    }

    #[Test]
    public function uneEmpreinteInventeeEstRefusee(): void
    {
        $cliente = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 3]);
        $panier = $this->panier();
        $panier->add($produit, 1);

        $this->assertCommandeRefusee($this->service($panier), $cliente, str_repeat('a', 64), 'panier a changé');
        self::assertSame(1, $panier->getItemCount(), 'Le panier doit rester intact.');
    }

    #[Test]
    public function unProduitDesactiveEntreLAffichageEtLaValidationFaitRefuserLaCommande(): void
    {
        $cliente = UserFactory::createOne();
        $garde = ProductFactory::createOne(['stock' => 3]);
        $retire = ProductFactory::createOne(['stock' => 3]);
        $panier = $this->panier();
        $panier->add($garde, 1);
        $panier->add($retire, 1);
        $empreinteAffichee = $panier->getEmpreinte();

        $retire->setActive(false);
        $this->em->flush();

        $this->assertCommandeRefusee($this->service($this->panier()), $cliente, $empreinteAffichee, 'panier a changé');
        self::assertSame(1, $this->panier()->getItemCount(), 'Seul le produit encore actif reste dans le panier.');
    }

    #[Test]
    public function unStockBaisseEntreLAffichageEtLaValidationFaitRefuserLaCommande(): void
    {
        $cliente = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 3]);
        $panier = $this->panier();
        $panier->add($produit, 3);
        $empreinteAffichee = $panier->getEmpreinte();

        // Le stock n'est plus modifiable par l'ORM (`updatable: false`) : UPDATE SQL puis relecture.
        $this->em->getConnection()->executeStatement('UPDATE product SET stock = :stock WHERE id = :id', ['stock' => 1, 'id' => $produit->getId()], ['id' => UuidType::NAME]);
        $this->em->refresh($produit);

        $this->assertCommandeRefusee($this->service($this->panier()), $cliente, $empreinteAffichee, 'panier a changé');
        self::assertSame(1, $this->panier()->getItemCount(), 'La quantité du panier est ramenée au stock, sans commande.');
    }

    #[Test]
    public function unTotalAuDessusDuPlafondDeLaColonneEstRefuse(): void
    {
        $cliente = UserFactory::createOne();
        $produit = ProductFactory::createOne(['priceInCents' => 2_000_000_000, 'stock' => 2]);
        $panier = $this->panier();
        $panier->add($produit, 2);
        $avant = $this->session->get('panier');

        $this->assertCommandeRefusee($this->service($panier), $cliente, $panier->getEmpreinte(), 'dépasse le maximum');

        self::assertSame($avant, $this->session->get('panier'), 'Le panier doit rester intact.');
    }

    #[Test]
    public function leSnapshotResteStableApresUneModificationDuProduit(): void
    {
        $cliente = UserFactory::createOne();
        $produit = ProductFactory::createOne(['name' => 'Piano Montclair M175', 'priceInCents' => 2_790_000, 'stock' => 3, 'active' => true]);
        $panier = $this->panier();
        $panier->add($produit, 1);
        $commande = $this->service($panier)->passerCommande($cliente, $panier->getEmpreinte());
        $idCommande = $commande->getId();

        $produit->setName('Piano renommé');
        $produit->setPriceInCents(9_999_999);
        $produit->setActive(false);
        $this->em->flush();
        $this->em->clear();

        $relue = $this->em->find(Order::class, $idCommande);
        $ligne = $relue->getItems()->first();
        self::assertSame('Piano Montclair M175', $ligne->getProductName(), 'Le nom du snapshot ne doit pas changer.');
        self::assertSame(2_790_000, $ligne->getUnitPriceInCents(), 'Le prix du snapshot ne doit pas changer.');
        self::assertSame(2_790_000, $relue->getTotalInCents(), 'Le total ne doit pas changer.');
    }

    #[Test]
    public function uneLigneAuDessusDuPlafondDeLaDemoEstRefuseeParLaReverification(): void
    {
        $cliente = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 10]);

        // Panier (simulé) qui laisserait passer 3 exemplaires alors que le plafond est de 2.
        $panier = $this->createStub(CartService::class);
        $panier->method('getLines')->willReturn([$produit->getId()->toRfc4122() => new CartLine($produit, 3)]);
        $panier->method('getQuantiteMaxParLigne')->willReturn(2);

        $this->assertCommandeRefusee($this->service($panier), $cliente, 'peu importe', 'que 2 exemplaire(s)');
    }
}
