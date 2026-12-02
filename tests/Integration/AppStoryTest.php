<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Story\AppStory;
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

    public function testLaStoryCreeUneSeuleCategorie(): void
    {
        self::assertSame(1, CategoryFactory::repository()->count(), 'Une seule catégorie doit exister.');

        /** @var Category $categorie */
        $categorie = CategoryFactory::first();
        self::assertSame('Pianos à queue', $categorie->getName(), 'La catégorie doit s\'appeler « Pianos à queue ».');
    }

    public function testLaStoryCreeLesProduitsAttendus(): void
    {
        /** @var list<Product> $produits */
        $produits = ProductFactory::all();

        self::assertCount(12, $produits, 'Douze produits sont attendus.');
        self::assertCount(1, ProductFactory::findBy(['active' => false]), 'Un produit inactif est attendu.');
        self::assertGreaterThanOrEqual(1, \count(ProductFactory::findBy(['stock' => 0])), 'Au moins un produit doit être en rupture.');

        foreach ($produits as $produit) {
            self::assertGreaterThanOrEqual(1_500_000, $produit->getPriceInCents(), 'Prix minimal : 15 000 € (en centimes).');
            self::assertLessThanOrEqual(18_000_000, $produit->getPriceInCents(), 'Prix maximal : 180 000 € (en centimes).');
            self::assertGreaterThanOrEqual(0, $produit->getStock());
            self::assertLessThanOrEqual(5, $produit->getStock());
            self::assertSame('Pianos à queue', $produit->getCategory()?->getName());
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
}
