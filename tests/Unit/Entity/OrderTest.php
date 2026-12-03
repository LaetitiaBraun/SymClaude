<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(Order::class)]
final class OrderTest extends TestCase
{
    use ClockSensitiveTrait;

    private function creerProduit(string $nom, int $prixEnCentimes): Product
    {
        return (new Product())->setName($nom)->setPriceInCents($prixEnCentimes);
    }

    #[Test]
    public function etatInitialEstUnPanierVide(): void
    {
        $commande = new Order(new User());

        self::assertSame(OrderStatus::Cart, $commande->getStatus(), "Une nouvelle commande doit être à l'état cart.");
        self::assertSame(0, $commande->getTotalInCents(), 'Le total initial doit être 0.');
        self::assertCount(0, $commande->getItems(), 'Aucune ligne attendue au départ.');
    }

    #[Test]
    public function addItemCalculeLeTotalEnCentimes(): void
    {
        $commande = new Order(new User());

        $commande->addItem($this->creerProduit('Piano droit', 199999), 2);
        $commande->addItem($this->creerProduit('Tabouret', 4999), 3);
        $commande->addItem($this->creerProduit('Métronome', 1), 1);

        // 2 * 199999 + 3 * 4999 + 1 = 399998 + 14997 + 1
        self::assertSame(414996, $commande->getTotalInCents(), 'Le total doit être la somme exacte des lignes.');
        self::assertCount(3, $commande->getItems(), 'Trois lignes attendues.');
    }

    #[Test]
    public function addItemEstRefuseHorsEtatCart(): void
    {
        $commande = new Order(new User());
        $commande->setMarking(OrderStatus::PendingPayment);

        $this->expectException(\LogicException::class);
        $commande->addItem($this->creerProduit('Piano', 100000), 1);
    }

    #[Test]
    public function addItemRefuseUnProduitDejaPresent(): void
    {
        $commande = new Order(new User());
        $produit = $this->creerProduit('Piano', 100000);
        $commande->addItem($produit, 1);

        $this->expectException(\LogicException::class);
        $commande->addItem($produit, 1);
    }

    #[Test]
    public function setMarkingMetAJourUpdatedAt(): void
    {
        $horloge = self::mockTime('2026-01-01 10:00:00');
        $commande = new Order(new User());
        $creation = $commande->getUpdatedAt();

        $horloge->sleep(3600);
        $commande->setMarking(OrderStatus::PendingPayment);

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus(), 'Le statut doit changer.');
        self::assertGreaterThan($creation, $commande->getUpdatedAt(), 'updatedAt doit avancer.');
        self::assertSame('2026-01-01 11:00:00', $commande->getUpdatedAt()->format('Y-m-d H:i:s'), "updatedAt doit valoir l'heure simulée.");
        self::assertEquals($creation, $commande->getCreatedAt(), 'createdAt ne doit pas changer.');
    }

    #[Test]
    public function getStatusEtGetMarkingRenvoientLaMemeValeur(): void
    {
        $commande = new Order(new User());
        self::assertSame($commande->getStatus(), $commande->getMarking(), "Même valeur attendue à l'état cart.");

        $commande->setMarking(OrderStatus::Paid);
        self::assertSame($commande->getStatus(), $commande->getMarking(), 'Même valeur attendue après changement.');
    }
}
