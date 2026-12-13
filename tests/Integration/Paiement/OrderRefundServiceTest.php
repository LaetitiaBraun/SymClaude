<?php

declare(strict_types=1);

namespace App\Tests\Integration\Paiement;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\RefundOutcome;
use App\Exception\RemboursementRefuseException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\PaymentGatewayInterface;
use App\Payment\Remboursement;
use App\Service\OrderRefundService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Remboursement par la passerelle (ADR 0012 § 3) : succès, refus, commande déjà traitée, montant incohérent.
 */
#[CoversClass(OrderRefundService::class)]
final class OrderRefundServiceTest extends KernelTestCase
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

    /**
     * @return array<string, mixed>
     */
    private function ligne(Order $commande): array
    {
        return $this->em()->getConnection()->fetchAssociative('SELECT status, refund_reference, refunded_at FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]) ?: [];
    }

    private function recharger(Order $commande): Order
    {
        $id = $commande->getId();
        $this->em()->clear();

        return $this->em()->find(Order::class, $id);
    }

    private function remplacerLaPasserelle(PaymentGatewayInterface $passerelle): void
    {
        self::getContainer()->set(PaymentGatewayInterface::class, $passerelle);
    }

    #[Test]
    public function unRemboursementReussiRemetLeStockDepuisPayeeEtEnregistreLaReference(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 1]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->payee()->create();

        $resultat = self::getContainer()->get(OrderRefundService::class)->rembourser($this->recharger($commande));

        self::assertSame(RefundOutcome::Refunded, $resultat);
        self::assertSame(3, $this->stock($produit), 'Une commande payée remboursée remet les pianos en stock.');
        $ligne = $this->ligne($commande);
        self::assertSame('refunded', $ligne['status']);
        self::assertSame('SIMU-RB-'.$commande->getId()->toRfc4122(), $ligne['refund_reference'], 'La référence de la passerelle est enregistrée.');
        self::assertNotNull($ligne['refunded_at']);
    }

    #[Test]
    public function unRemboursementDUneCommandeExpedieeNeRemetPasEnStock(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 1]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->expediee()->create();

        $resultat = self::getContainer()->get(OrderRefundService::class)->rembourser($this->recharger($commande));

        self::assertSame(RefundOutcome::Refunded, $resultat);
        self::assertSame(1, $this->stock($produit), 'Une commande expédiée remboursée n\'est pas remise en stock.');
        self::assertStringStartsWith('SIMU-RB-', (string) $this->ligne($commande)['refund_reference']);
    }

    #[Test]
    public function unRefusDeLaPasserelleNeModifieRienEtLEntityManagerResteUtilisable(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 1]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->payee()->create();
        $passerelle = $this->createMock(PaymentGatewayInterface::class);
        $passerelle->expects(self::once())->method('refund')->willThrowException(new RemboursementRefuseException('Refusé.'));
        $this->remplacerLaPasserelle($passerelle);

        $resultat = self::getContainer()->get(OrderRefundService::class)->rembourser($this->recharger($commande));

        self::assertSame(RefundOutcome::GatewayRefused, $resultat);
        self::assertSame(1, $this->stock($produit), 'Le stock ne doit pas bouger après un refus.');
        $ligne = $this->ligne($commande);
        self::assertSame('paid', $ligne['status'], 'L\'état ne doit pas changer.');
        self::assertNull($ligne['refund_reference']);
        self::assertNull($ligne['refunded_at']);
        self::assertTrue($this->em()->isOpen(), 'L\'EntityManager doit être de nouveau utilisable.');
        self::assertNotNull($this->em()->find(Order::class, $commande->getId()), 'Une lecture doit fonctionner après le refus.');
    }

    #[Test]
    public function uneCommandeDejaRembourseeRenvoieAlreadyProcessedSansAppelerLaPasserelle(): void
    {
        self::bootKernel();
        $passerelle = $this->createMock(PaymentGatewayInterface::class);
        $passerelle->expects(self::never())->method('refund');
        $this->remplacerLaPasserelle($passerelle);

        // Remplacement avant toute fabrique : la passerelle est instanciée dès le premier `refund` joué.
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->remboursee()->create();

        $resultat = self::getContainer()->get(OrderRefundService::class)->rembourser($this->recharger($commande));

        self::assertSame(RefundOutcome::AlreadyProcessed, $resultat);
    }

    #[Test]
    public function unMontantIncoherentLeveUneLogicExceptionEtNeModifieRien(): void
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => 1]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->payee()->create();
        $passerelle = $this->createStub(PaymentGatewayInterface::class);
        $passerelle->method('refund')->willReturn(new Remboursement('X-1', $commande->getTotalInCents() - 1));
        $this->remplacerLaPasserelle($passerelle);

        try {
            self::getContainer()->get(OrderRefundService::class)->rembourser($this->recharger($commande));
            self::fail('LogicException attendue pour un montant incohérent.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('incohérent', $e->getMessage());
        }

        self::assertSame(1, $this->stock($produit));
        self::assertSame('paid', $this->ligne($commande)['status']);
    }
}
