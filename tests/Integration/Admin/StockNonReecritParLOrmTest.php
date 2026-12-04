<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Product;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Régression B5 de l'étape 10 (ADR 0007, § 3) : `Product::$stock` est `updatable: false`, l'ORM ne l'écrit
 * jamais dans un UPDATE, même si la propriété change en mémoire.
 */
#[CoversClass(Product::class)]
final class StockNonReecritParLOrmTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    #[Test]
    public function unDecrementSqlSurvitALaModificationDuNomDUnPianoGere(): void
    {
        $id = ProductFactory::createOne(['stock' => 5, 'name' => 'Nom initial'])->getId();
        $this->em()->clear();
        $piano = $this->em()->find(Product::class, $id);
        self::assertSame(5, $piano->getStock());

        // Vente concurrente : décrément atomique pendant que le piano est chargé en mémoire.
        $this->em()->getConnection()->executeStatement('UPDATE product SET stock = stock - 2 WHERE id = :id', ['id' => $id->toBinary()]);
        $piano->setName('Nom modifié');
        $this->em()->flush();

        self::assertSame(3, $this->stockEnBase($piano), 'Le flush ne doit pas réécrire le stock lu avant la vente.');
        self::assertSame('Nom modifié', $this->em()->getConnection()->fetchOne('SELECT name FROM product WHERE id = :id', ['id' => $id->toBinary()]));
    }

    #[Test]
    public function memeUnSetStockSurUneEntiteGereeNEstPasEcritApresLInsertion(): void
    {
        $id = ProductFactory::createOne(['stock' => 5])->getId();
        $this->em()->clear();
        $piano = $this->em()->find(Product::class, $id);

        $piano->setStock(999);
        $piano->setName('Autre nom');
        $this->em()->flush();

        self::assertSame(5, $this->stockEnBase($piano), '`updatable: false` : jamais de UPDATE du stock.');
    }

    #[Test]
    public function leStockInitialEstEcritALInsertion(): void
    {
        $piano = ProductFactory::createOne(['stock' => 7]);

        self::assertSame(7, $this->stockEnBase($piano));
    }
}
