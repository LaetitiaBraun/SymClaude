<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Service\Admin\StockAdjuster;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(StockAdjuster::class)]
final class StockAdjusterTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function service(): StockAdjuster
    {
        return self::getContainer()->get(StockAdjuster::class);
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    #[Test]
    public function uneVariationPositiveAugmenteLeStockEtRenvoieLeNouveauStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);

        self::assertSame(7, $this->service()->ajuster($produit, 3));
        self::assertSame(7, $this->stockEnBase($produit));
    }

    #[Test]
    public function uneVariationNegativeAutoriseeDiminueLeStockJusquaZero(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);

        self::assertSame(1, $this->service()->ajuster($produit, -3));
        self::assertSame(0, $this->service()->ajuster($produit, -1));
        self::assertSame(0, $this->stockEnBase($produit));
    }

    #[Test]
    public function uneVariationRendantLeStockNegatifEstRefuseeSansRienChanger(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);

        self::assertNull($this->service()->ajuster($produit, -3), 'Le refus renvoie null.');
        self::assertSame(2, $this->stockEnBase($produit));
    }

    #[Test]
    public function laBorneHauteEstRespecteeSansDebordement(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->executeStatement('UPDATE product SET stock = :s WHERE id = :id', ['s' => StockAdjuster::STOCK_MAXIMUM - 1, 'id' => $produit->getId()->toBinary()]);

        self::assertNull($this->service()->ajuster($produit, 2), 'Dépasser 2 147 483 647 est refusé.');
        self::assertSame(StockAdjuster::STOCK_MAXIMUM - 1, $this->stockEnBase($produit));
        self::assertSame(StockAdjuster::STOCK_MAXIMUM, $this->service()->ajuster($produit, 1), 'Atteindre exactement le maximum est permis.');
    }

    #[Test]
    public function unProduitInexistantEstRefuse(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->executeStatement('DELETE FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);

        self::assertNull($this->service()->ajuster($produit, 1));
    }

    #[Test]
    public function lAjustementEstCommutatifAvecUnDecrementDeVenteEnSql(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();

        $connexion->executeStatement('UPDATE product SET stock = stock - 2 WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
        $this->service()->ajuster($produit, 4);

        self::assertSame(7, $this->stockEnBase($produit), '5 - 2 + 4 = 7, quel que soit l\'ordre.');
    }
}
