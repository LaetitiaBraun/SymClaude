<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Product;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\UuidV7;

#[CoversClass(Product::class)]
final class ProductTest extends TestCase
{
    use ClockSensitiveTrait;

    #[Test]
    public function valeursParDefaut(): void
    {
        $produit = new Product();

        self::assertTrue($produit->isActive(), 'Un produit est actif par défaut.');
        self::assertSame(0, $produit->getStock(), 'Stock à 0 par défaut.');
        self::assertSame(0, $produit->getPriceInCents(), 'Prix à 0 par défaut.');
    }

    #[Test]
    public function setImageFileAvecUnFichierMetAJourUpdatedAt(): void
    {
        $horloge = self::mockTime('2026-01-01 10:00:00');
        $produit = new Product();
        $horloge->sleep(60);

        $produit->setImageFile(new File('/chemin/inexistant.jpg', false));

        self::assertSame('2026-01-01 10:01:00', $produit->getUpdatedAt()->format('Y-m-d H:i:s'), 'updatedAt doit être rafraîchi.');
    }

    #[Test]
    public function setImageFileNullNeChangePasUpdatedAt(): void
    {
        $horloge = self::mockTime('2026-01-01 10:00:00');
        $produit = new Product();
        $avant = $produit->getUpdatedAt();
        $horloge->sleep(60);

        $produit->setImageFile(null);

        self::assertEquals($avant, $produit->getUpdatedAt(), 'updatedAt ne doit pas bouger avec null.');
        self::assertNull($produit->getImageFile());
    }

    #[Test]
    public function lIdentifiantEstUnUuidV7(): void
    {
        self::assertInstanceOf(UuidV7::class, (new Product())->getId(), "L'identifiant doit être un UUIDv7.");
    }
}
