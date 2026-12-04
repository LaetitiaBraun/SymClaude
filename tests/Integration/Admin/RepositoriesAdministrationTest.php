<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Enum\OrderStatus;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(OrderRepository::class)]
#[CoversClass(ProductRepository::class)]
final class RepositoriesAdministrationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function countByStatusRenvoieTousLesStatutsAvecZeroParDefaut(): void
    {
        $comptes = self::getContainer()->get(OrderRepository::class)->countByStatus();

        self::assertSame(array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases()), array_keys($comptes));
        self::assertSame(0, array_sum($comptes));
    }

    #[Test]
    public function countByStatusCompteChaqueStatut(): void
    {
        $piano = ProductFactory::createOne(['stock' => 9]);
        OrderFactory::new()->avecLignes([[$piano, 1]])->payee()->many(2)->create();
        OrderFactory::new()->avecLignes([[$piano, 1]])->enAttenteDePaiement()->create();
        OrderFactory::new()->avecLignes([[$piano, 1]])->remboursee()->create();

        $comptes = self::getContainer()->get(OrderRepository::class)->countByStatus();

        self::assertSame(2, $comptes['paid']);
        self::assertSame(1, $comptes['pending_payment']);
        self::assertSame(1, $comptes['refunded']);
        self::assertSame(0, $comptes['shipped']);
        self::assertSame(0, $comptes['cart']);
        self::assertSame(0, $comptes['cancelled']);
        self::assertIsInt($comptes['paid']);
    }

    #[Test]
    public function countForUserNeCompteQueLesCommandesDuCompte(): void
    {
        $cliente = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $piano = ProductFactory::createOne();
        OrderFactory::new()->avecLignes([[$piano, 1]])->payee()->create(['user' => $cliente]);
        OrderFactory::new()->avecLignes([[$piano, 1]])->annulee()->create(['user' => $cliente]);
        OrderFactory::new()->avecLignes([[$piano, 1]])->payee()->create(['user' => $autre]);
        $depot = self::getContainer()->get(OrderRepository::class);

        self::assertSame(2, $depot->countForUser($cliente));
        self::assertSame(1, $depot->countForUser($autre));
        self::assertSame(0, $depot->countForUser(UserFactory::createOne()));
    }

    #[Test]
    public function countActiveOutOfStockIgnoreLesInactifsEtLesPianosEnStock(): void
    {
        ProductFactory::createOne(['stock' => 0, 'active' => true]);
        ProductFactory::createOne(['stock' => 0, 'active' => true]);
        ProductFactory::createOne(['stock' => 0, 'active' => false]);
        ProductFactory::createOne(['stock' => 1, 'active' => true]);

        self::assertSame(2, self::getContainer()->get(ProductRepository::class)->countActiveOutOfStock());
    }

    #[Test]
    public function countByCategoryUtiliseLIdentifiantRfc4122EnCleEtOmetLesCategoriesVides(): void
    {
        $a = CategoryFactory::createOne();
        $b = CategoryFactory::createOne();
        CategoryFactory::createOne();
        ProductFactory::createMany(3, ['category' => $a]);
        ProductFactory::createOne(['category' => $b, 'active' => false]);

        $comptes = self::getContainer()->get(ProductRepository::class)->countByCategory();

        self::assertSame([
            $a->getId()->toRfc4122() => 3,
            $b->getId()->toRfc4122() => 1,
        ], $comptes, 'Clés au format RFC 4122, pianos inactifs inclus, catégorie vide absente.');
    }
}
