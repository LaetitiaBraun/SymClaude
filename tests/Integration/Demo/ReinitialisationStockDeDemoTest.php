<?php

declare(strict_types=1);

namespace App\Tests\Integration\Demo;

use App\Demo\CatalogueDeDemo;
use App\Demo\ReinitialisationStockDeDemo;
use App\Entity\Product;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\force;

/** Pianos créés sans image (aucun dessin coûteux) avec l'identifiant déterministe de la démo. */
#[CoversClass(ReinitialisationStockDeDemo::class)]
final class ReinitialisationStockDeDemoTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function leStockDesPianosDroitsEstRemisALaValeurDuCatalogue(): void
    {
        $pianos = CatalogueDeDemo::pianos();
        // Rang 12 : stock initial 5 ; rang 16 : stock initial 0.
        self::assertSame(5, $pianos[12]->stock);
        self::assertSame(0, $pianos[16]->stock);
        ProductFactory::createOne(['id' => force($pianos[12]->id()), 'name' => $pianos[12]->nom, 'stock' => 1]);
        ProductFactory::createOne(['id' => force($pianos[16]->id()), 'name' => $pianos[16]->nom, 'stock' => 2]);
        $autre = ProductFactory::createOne(['name' => 'Piano hors démo', 'stock' => 7]);

        $modifiees = self::getContainer()->get(ReinitialisationStockDeDemo::class)->reinitialiser();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        self::assertSame(2, $modifiees, 'Deux pianos droits de démo sont remis à leur stock.');
        self::assertSame(5, $em->find(Product::class, $pianos[12]->id())?->getStock(), 'Le piano de rang 12 retrouve un stock de 5.');
        self::assertSame(0, $em->find(Product::class, $pianos[16]->id())?->getStock(), 'Le piano de rang 16 retrouve un stock de 0.');
        self::assertSame(7, $em->find(Product::class, $autre->getId())?->getStock(), 'Un piano hors démo n\'est pas touché.');
    }
}
