<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Payment\PaiementAutorise;
use App\Payment\Passerelle;
use App\Workflow\OrderContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * `setMarking(Paid)` pose la passerelle et la référence du paiement une seule fois depuis le contexte (ADR 0013 § 6).
 */
#[CoversClass(Order::class)]
final class OrderPaiementTest extends TestCase
{
    private function commande(): Order
    {
        $commande = new Order(new User());
        $commande->addItem((new Product())->setName('Piano')->setPriceInCents(1_650_000), 2);
        $commande->setMarking(OrderStatus::PendingPayment);

        return $commande;
    }

    #[Test]
    public function lePaiementEstPoseUneSeuleFoisDepuisLeContexte(): void
    {
        $commande = $this->commande();

        $commande->setMarking(OrderStatus::Paid, [OrderContext::PAIEMENT => new PaiementAutorise(Passerelle::Stripe, 'pi_test_1', 3_300_000)]);
        self::assertSame(Passerelle::Stripe, $commande->getPaymentGateway());
        self::assertSame('pi_test_1', $commande->getPaymentReference());

        // Un second marking (rejeu, autre contexte) ne remplace rien.
        $commande->setMarking(OrderStatus::Paid, [OrderContext::PAIEMENT => new PaiementAutorise(Passerelle::Stripe, 'pi_test_2', 3_300_000)]);
        self::assertSame('pi_test_1', $commande->getPaymentReference());
    }

    #[Test]
    public function sansPaiementDansLeContexteLesColonnesRestentNulles(): void
    {
        $commande = $this->commande();

        $commande->setMarking(OrderStatus::Paid, [OrderContext::SANS_EFFETS => true]);

        self::assertNull($commande->getPaymentGateway(), 'Fabrique de démo : considérée comme simulée.');
        self::assertNull($commande->getPaymentReference());
    }

    #[Test]
    public function unMontantIncoherentEstRefuse(): void
    {
        $commande = $this->commande();

        $this->expectException(\LogicException::class);
        $commande->setMarking(OrderStatus::Paid, [OrderContext::PAIEMENT => new PaiementAutorise(Passerelle::Stripe, 'pi_test_1', 3_299_999)]);
    }

    #[Test]
    public function uneReferenceVideEstRefusee(): void
    {
        $commande = $this->commande();

        $this->expectException(\LogicException::class);
        $commande->setMarking(OrderStatus::Paid, [OrderContext::PAIEMENT => new PaiementAutorise(Passerelle::Stripe, '', 3_300_000)]);
    }

    #[Test]
    public function lesAutresEtatsIgnorentLePaiementDuContexte(): void
    {
        $commande = new Order(new User());

        $commande->setMarking(OrderStatus::PendingPayment, [OrderContext::PAIEMENT => new PaiementAutorise(Passerelle::Stripe, 'pi_x', 0)]);

        self::assertNull($commande->getPaymentReference());
    }
}
