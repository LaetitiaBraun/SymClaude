<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Demo\IdentifiantDeDemo;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Story\AppStory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Vérifie les données de démo de `AppStory`.
 *
 * Exige la base `app_test` (jamais la base de dev), remise à zéro par `ResetDatabase`.
 */
final class AppStoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
        AppStory::load();
    }

    public function testLaStoryCreeLesDeuxCategories(): void
    {
        self::assertCount(2, CategoryFactory::repository(), 'Deux catégories doivent exister.');

        self::assertSame('Pianos à queue', CategoryFactory::findBy(['slug' => 'pianos-a-queue'])[0]->getName());
        self::assertSame('Pianos droits', CategoryFactory::findBy(['slug' => 'pianos-droits'])[0]->getName());
    }

    public function testLaStoryCreeLesProduitsAttendus(): void
    {
        /** @var list<Product> $produits */
        $produits = ProductFactory::all();

        self::assertCount(24, $produits, 'Vingt-quatre produits sont attendus.');
        self::assertCount(2, ProductFactory::findBy(['active' => false]), 'Deux produits inactifs sont attendus (un par catégorie).');
        self::assertGreaterThanOrEqual(1, \count(ProductFactory::findBy(['stock' => 0])), 'Au moins un produit doit être en rupture.');

        foreach ($produits as $produit) {
            self::assertGreaterThanOrEqual(390_000, $produit->getPriceInCents(), 'Prix minimal : 3 900 € (en centimes).');
            self::assertLessThanOrEqual(18_000_000, $produit->getPriceInCents(), 'Prix maximal : 180 000 € (en centimes).');
            self::assertGreaterThanOrEqual(0, $produit->getStock());
            self::assertLessThanOrEqual(6, $produit->getStock());
            self::assertContains($produit->getCategory()?->getSlug(), ['pianos-a-queue', 'pianos-droits']);
        }
    }

    public function testLaStoryCreeUnAdministrateurEtDesClientsAvecMotDePasseHache(): void
    {
        /** @var User $admin */
        $admin = UserFactory::findBy(['email' => 'admin@example.com'])[0];
        self::assertContains('ROLE_ADMIN', $admin->getRoles(), 'Le compte admin doit avoir ROLE_ADMIN.');
        self::assertCount(2, UserFactory::findBy(['email' => ['client1@example.com', 'client2@example.com']]));

        self::assertNotSame(UserFactory::DEV_PASSWORD, $admin->getPassword(), 'Le mot de passe ne doit pas être stocké en clair.');
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue(
            $hasher->isPasswordValid($admin, UserFactory::DEV_PASSWORD),
            'Le hash doit correspondre au mot de passe de dev.',
        );
    }

    #[Test]
    public function client1ADesCommandesDeDemoDansLesQuatreEtats(): void
    {
        /** @var User $client1 */
        $client1 = UserFactory::findBy(['email' => 'client1@example.com'])[0];

        /** @var list<Order> $commandes */
        $commandes = OrderFactory::findBy(['user' => $client1]);
        $statuts = array_map(static fn (Order $c): OrderStatus => $c->getStatus(), $commandes);

        self::assertCount(4, $commandes, 'client1 doit avoir quatre commandes.');
        self::assertEqualsCanonicalizing(
            [OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled],
            $statuts,
            'Les quatre états attendus : en attente de paiement, payée, expédiée, annulée.',
        );
    }

    #[Test]
    public function lesProduitsOntLesUuidV7DeterministesDeLUtilitaire(): void
    {
        $produits = ProductFactory::all();
        self::assertCount(24, $produits);
        foreach ($produits as $produit) {
            self::assertSame(7, (int) $produit->getId()->toRfc4122()[14], \sprintf('UUIDv7 attendu pour « %s ».', $produit->getName()));
        }

        // Rang 1 dans la liste de la story : « Atelier Kerlouan K155 ».
        $kerlouan = ProductFactory::findBy(['name' => 'Atelier Kerlouan K155'])[0];
        self::assertTrue(
            IdentifiantDeDemo::uuidV7('Atelier Kerlouan K155', 1)->equals($kerlouan->getId()),
            "L'UUID de « Atelier Kerlouan K155 » doit être celui calculé par l'utilitaire.",
        );
    }

    #[Test]
    public function lHistoriqueDeClient1EstTrieParIdentifiantDecroissantDuPlusRecentAuPlusAncien(): void
    {
        $client1 = UserFactory::findBy(['email' => 'client1@example.com'])[0];
        $ids = array_map(
            static fn (Order $c): string => $c->getId()->toRfc4122(),
            OrderFactory::repository()->findBy(['user' => $client1], ['id' => 'DESC']),
        );

        self::assertSame(
            array_map(
                static fn (string $cle, int $r): string => IdentifiantDeDemo::uuidV7($cle, $r)->toRfc4122(),
                ['commande-4-en-attente', 'commande-3-annulee', 'commande-2-payee', 'commande-1-expediee'],
                [3, 2, 1, 0],
            ),
            $ids,
            'La commande en attente (la plus récente) doit venir en premier.',
        );
    }

    #[Test]
    public function client2NAAucuneCommande(): void
    {
        /** @var User $client2 */
        $client2 = UserFactory::findBy(['email' => 'client2@example.com'])[0];

        self::assertCount(0, OrderFactory::findBy(['user' => $client2]), 'client2 doit avoir un historique vide.');
        self::assertCount(4, OrderFactory::repository(), 'Quatre commandes de démo au total.');
    }

    #[Test]
    public function leTotalDeChaqueCommandeDeDemoEgaleLaSommeDeSesLignes(): void
    {
        /** @var list<Order> $commandes */
        $commandes = OrderFactory::all();

        foreach ($commandes as $commande) {
            $somme = 0;
            foreach ($commande->getItems() as $ligne) {
                self::assertSame($ligne->getProduct()?->getPriceInCents(), $ligne->getUnitPriceInCents(), 'Le snapshot doit reprendre le prix du produit.');
                $somme += $ligne->getUnitPriceInCents() * $ligne->getQuantity();
            }
            self::assertGreaterThanOrEqual(1, \count($commande->getItems()), 'Une ou deux lignes attendues.');
            self::assertLessThanOrEqual(2, \count($commande->getItems()), 'Une ou deux lignes attendues.');
            self::assertSame($somme, $commande->getTotalInCents(), \sprintf('Total de la commande « %s » égal à la somme des lignes.', $commande->getStatus()->value));
        }
    }

    #[Test]
    public function lesCommandesDeDemoNeToucheNtPasAuStock(): void
    {
        $stocks = [];
        foreach (ProductFactory::all() as $produit) {
            $stocks[$produit->getName()] = $produit->getStock();
        }

        self::assertSame(4, $stocks['Maison Valdorne Petit Crapaud'], 'Stock inchangé : le décrément a lieu au paiement (étape 10).');
        self::assertSame(2, $stocks['Montclair M175'], 'Stock inchangé.');
    }

    #[Test]
    public function lesPianosEtLaCategorieDeDemoSontTraduitsEnAnglaisEtEnJaponais(): void
    {
        /** @var Category $queue */
        $queue = CategoryFactory::findBy(['slug' => 'pianos-a-queue'])[0];
        self::assertSame('Grand pianos', $queue->getNameEn());
        self::assertSame('グランドピアノ', $queue->getNameJa());
        /** @var Category $droits */
        $droits = CategoryFactory::findBy(['slug' => 'pianos-droits'])[0];
        self::assertSame('Upright pianos', $droits->getNameEn());
        self::assertSame('アップライトピアノ', $droits->getNameJa());

        foreach (ProductFactory::all() as $produit) {
            self::assertNotSame('', trim((string) $produit->getNameEn()), 'Nom anglais de '.$produit->getName());
            self::assertNotSame('', trim((string) $produit->getNameJa()), 'Nom japonais de '.$produit->getName());
            self::assertNotSame('', trim((string) $produit->getDescriptionEn()));
            self::assertMatchesRegularExpression('/\p{Han}|\p{Hiragana}/u', (string) $produit->getDescriptionJa());
            self::assertSame([], $produit->getLanguesSansTraduction(), $produit->getName().' est complet.');
        }
    }

    #[Test]
    public function lesCommandesDeDemoSontEnFrancais(): void
    {
        $commandes = OrderFactory::all();
        self::assertNotEmpty($commandes);
        foreach ($commandes as $commande) {
            self::assertSame(\App\Enum\Langue::Francais, $commande->getLocale());
        }
    }

    #[Test]
    public function chaqueCategorieCompteDouzePianosDeLaBonneFormeEtLeRangVingtTroisEstInactif(): void
    {
        /** @var Category $queue */
        $queue = CategoryFactory::findBy(['slug' => 'pianos-a-queue'])[0];
        /** @var Category $droits */
        $droits = CategoryFactory::findBy(['slug' => 'pianos-droits'])[0];

        self::assertSame(\App\Enum\FormeDePiano::Queue, $queue->getForme());
        self::assertSame(\App\Enum\FormeDePiano::Droit, $droits->getForme());
        self::assertCount(12, ProductFactory::findBy(['category' => $queue]), '12 pianos à queue.');
        self::assertCount(12, ProductFactory::findBy(['category' => $droits]), '12 pianos droits.');

        $dernier = \App\Demo\CatalogueDeDemo::pianos()[23];
        $produit = ProductFactory::find($dernier->id());
        self::assertFalse($produit->isActive(), 'Le piano du rang 23 est inactif.');
        self::assertSame($droits->getId()->toRfc4122(), $produit->getCategory()?->getId()->toRfc4122());
    }
}
