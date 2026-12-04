<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\EventSubscriber\OrderRefundedSubscriber;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(OrderRefundedSubscriber::class)]
final class OrderRefundedSubscriberTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    private function rembourser(Order $commande): bool
    {
        $id = $commande->getId();
        $this->em()->clear();

        return self::getContainer()->get(OrderTransitioner::class)->appliquer($this->em()->find(Order::class, $id), OrderTransition::REFUND);
    }

    #[Test]
    public function leRemboursementDUneCommandePayeeRemetToutesLesLignesEnStock(): void
    {
        $a = ProductFactory::createOne(['stock' => 1]);
        $b = ProductFactory::createOne(['stock' => 0]);
        $commande = OrderFactory::new()->avecLignes([[$a, 2], [$b, 3]])->payee()->create();

        self::assertTrue($this->rembourser($commande));

        self::assertSame(3, $this->stock($a));
        self::assertSame(3, $this->stock($b));
    }

    #[Test]
    public function leRemboursementDUneCommandeExpedieeNeTouchePasAuStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 1]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->expediee()->create();

        self::assertTrue($this->rembourser($commande));

        self::assertSame(1, $this->stock($produit));
    }

    #[Test]
    public function unProduitDesactiveEstRemisEnStockQuandMeme(): void
    {
        $produit = ProductFactory::createOne(['stock' => 1, 'active' => false]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->payee()->create();

        $this->rembourser($commande);

        self::assertSame(3, $this->stock($produit));
        self::assertSame(0, (int) $this->em()->getConnection()->fetchOne('SELECT active FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]), 'Le piano ne redevient pas visible.');
    }

    #[Test]
    public function unProduitSupprimeEstIgnoreEtLeRemboursementAbouti(): void
    {
        $supprime = ProductFactory::createOne(['stock' => 1]);
        $conserve = ProductFactory::createOne(['stock' => 1]);
        $commande = OrderFactory::new()->avecLignes([[$supprime, 2], [$conserve, 2]])->payee()->create();
        $this->em()->getConnection()->executeStatement('DELETE FROM product WHERE id = :id', ['id' => $supprime->getId()->toBinary()]);

        self::assertTrue($this->rembourser($commande), 'Le remboursement ne doit pas être bloqué.');

        $statut = $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
        self::assertSame('refunded', $statut);
        self::assertSame(3, $this->stock($conserve), 'La ligne avec produit reste remise en stock.');
    }

    #[Test]
    public function leContexteSansEffetsNeRemetRienEnStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 1]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->payee()->create();

        self::getContainer()->get('state_machine.order_process')->apply($commande, OrderTransition::REFUND, [OrderContext::SANS_EFFETS => true]);
        $this->em()->flush();

        self::assertSame(1, $this->stock($produit), 'Les fabriques ne doivent pas modifier le stock.');
    }

    #[Test]
    public function unSecondRemboursementEstRefuseEtNeRemetPasDeuxFoisEnStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 1]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->payee()->create();

        self::assertTrue($this->rembourser($commande));
        self::assertFalse($this->rembourser($commande));

        self::assertSame(3, $this->stock($produit));
    }
}
