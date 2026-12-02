<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrderItem::class)]
final class OrderItemTest extends TestCase
{
    private function creerProduit(?string $nom = 'Piano droit', int $prix = 150000, ?string $image = 'piano.jpg'): Product
    {
        $produit = (new Product())->setPriceInCents($prix)->setImageFilename($image);
        if (null !== $nom) {
            $produit->setName($nom);
        }

        return $produit;
    }

    #[Test]
    public function leSnapshotResteInchangeApresModificationDuProduit(): void
    {
        $commande = new Order(new User());
        $produit = $this->creerProduit();
        $ligne = $commande->addItem($produit, 2);

        $produit->setPriceInCents(1)->setName('Autre nom')->setImageFilename('autre.png');

        self::assertSame(150000, $ligne->getUnitPriceInCents(), 'Le prix figé ne doit pas changer.');
        self::assertSame('Piano droit', $ligne->getProductName(), 'Le nom figé ne doit pas changer.');
        self::assertSame('piano.jpg', $ligne->getProductImage(), "L'image figée ne doit pas changer.");
        self::assertSame(300000, $ligne->getLineTotalInCents(), 'Le total de ligne reste celui du snapshot.');
        self::assertSame($produit, $ligne->getProduct(), 'Le lien vers le produit est conservé.');
    }

    #[Test]
    public function uneQuantiteNulleEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new OrderItem(new Order(new User()), $this->creerProduit(), 0);
    }

    #[Test]
    public function unPrixNegatifEstRefuse(): void
    {
        // Product::setPriceInCents() n'a pas de garde : un prix négatif peut donc être créé (la contrainte
        // Assert\PositiveOrZero n'agit qu'à la validation), et c'est OrderItem qui doit le refuser.
        $this->expectException(\InvalidArgumentException::class);
        new OrderItem(new Order(new User()), $this->creerProduit(prix: -1), 1);
    }

    #[Test]
    public function unProduitSansNomEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new OrderItem(new Order(new User()), $this->creerProduit(nom: null), 1);
    }

    #[Test]
    public function leTotalDeLigneEstCorrect(): void
    {
        $ligne = new OrderItem(new Order(new User()), $this->creerProduit(prix: 1999), 3);

        self::assertSame(5997, $ligne->getLineTotalInCents(), '3 x 19,99 EUR = 5997 centimes.');
        self::assertSame(3, $ligne->getQuantity());
    }
}
