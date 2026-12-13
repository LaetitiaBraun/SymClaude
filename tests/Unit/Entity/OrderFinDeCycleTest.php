<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\Enum\Transporteur;
use App\Payment\Remboursement;
use App\Workflow\DonneesExpedition;
use App\Workflow\OrderContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Données d'expédition, de remboursement et d'annulation posées par Order::setMarking() depuis le contexte
 * du workflow (ADR 0012 § 2 à 4), une seule fois et sans setter.
 */
#[CoversClass(Order::class)]
final class OrderFinDeCycleTest extends TestCase
{
    use ClockSensitiveTrait;

    #[Test]
    public function lExpeditionPoseTransporteurNumeroEtDate(): void
    {
        self::mockTime('2026-12-13 10:00:00');
        $commande = new Order(new User());

        $commande->setMarking(OrderStatus::Shipped, [OrderContext::EXPEDITION => new DonneesExpedition(Transporteur::Pianissimo, 'PN-AAAA-BBBB-CCCC')]);

        self::assertSame(Transporteur::Pianissimo, $commande->getCarrier());
        self::assertSame('PN-AAAA-BBBB-CCCC', $commande->getTrackingNumber());
        self::assertSame('2026-12-13 10:00:00', $commande->getShippedAt()?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function lExpeditionNEstPoseQuUneSeuleFois(): void
    {
        self::mockTime('2026-12-13 10:00:00');
        $commande = new Order(new User());
        $commande->setMarking(OrderStatus::Shipped, [OrderContext::EXPEDITION => new DonneesExpedition(Transporteur::Pianissimo, 'PN-AAAA-BBBB-CCCC')]);

        self::mockTime('2026-12-14 12:00:00');
        $commande->setMarking(OrderStatus::Shipped, [OrderContext::EXPEDITION => new DonneesExpedition(Transporteur::Pianissimo, 'PN-ZZZZ-ZZZZ-ZZZZ')]);

        self::assertSame('PN-AAAA-BBBB-CCCC', $commande->getTrackingNumber(), 'Le numéro ne doit pas être remplacé.');
        self::assertSame('2026-12-13 10:00:00', $commande->getShippedAt()?->format('Y-m-d H:i:s'), 'La date ne doit pas être remplacée.');
    }

    #[Test]
    public function leRemboursementPoseReferenceEtDateUneSeuleFois(): void
    {
        self::mockTime('2026-12-13 10:00:00');
        $commande = new Order(new User());
        $commande->setMarking(OrderStatus::Refunded, [OrderContext::REMBOURSEMENT => new Remboursement('SIMU-RB-1', 1000)]);

        self::mockTime('2026-12-14 12:00:00');
        $commande->setMarking(OrderStatus::Refunded, [OrderContext::REMBOURSEMENT => new Remboursement('SIMU-RB-2', 1000)]);

        self::assertSame('SIMU-RB-1', $commande->getRefundReference());
        self::assertSame('2026-12-13 10:00:00', $commande->getRefundedAt()?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function lAnnulationPoseMotifEtDateUneSeuleFois(): void
    {
        self::mockTime('2026-12-13 10:00:00');
        $commande = new Order(new User());
        $commande->setMarking(OrderStatus::Cancelled, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Cliente]);

        self::mockTime('2026-12-14 12:00:00');
        $commande->setMarking(OrderStatus::Cancelled, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Administration]);

        self::assertSame(MotifAnnulation::Cliente, $commande->getCancellationReason());
        self::assertSame('2026-12-13 10:00:00', $commande->getCancelledAt()?->format('Y-m-d H:i:s'));
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function etatsSansContexte(): iterable
    {
        yield 'expédiée' => [OrderStatus::Shipped];
        yield 'remboursée' => [OrderStatus::Refunded];
        yield 'annulée' => [OrderStatus::Cancelled];
    }

    #[Test]
    #[DataProvider('etatsSansContexte')]
    public function unEtatDeFinSansSonContexteLeveUneLogicException(OrderStatus $etat): void
    {
        $commande = new Order(new User());

        $this->expectException(\LogicException::class);
        $commande->setMarking($etat);
    }

    #[Test]
    public function unContexteDeMauvaisTypeEstRefuse(): void
    {
        $commande = new Order(new User());

        $this->expectException(\LogicException::class);
        $commande->setMarking(OrderStatus::Cancelled, [OrderContext::MOTIF_ANNULATION => 'cliente']);
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function autresEtats(): iterable
    {
        yield 'panier' => [OrderStatus::Cart];
        yield 'en attente de paiement' => [OrderStatus::PendingPayment];
        yield 'payée' => [OrderStatus::Paid];
    }

    #[Test]
    #[DataProvider('autresEtats')]
    public function lesAutresEtatsNePosentAucuneDonneeDeFinDeCycle(OrderStatus $etat): void
    {
        $commande = new Order(new User());

        $commande->setMarking($etat, [
            OrderContext::EXPEDITION => new DonneesExpedition(Transporteur::Pianissimo, 'PN-AAAA-BBBB-CCCC'),
            OrderContext::REMBOURSEMENT => new Remboursement('SIMU-RB-1', 0),
            OrderContext::MOTIF_ANNULATION => MotifAnnulation::Cliente,
        ]);

        self::assertNull($commande->getShippedAt());
        self::assertNull($commande->getCarrier());
        self::assertNull($commande->getTrackingNumber());
        self::assertNull($commande->getRefundedAt());
        self::assertNull($commande->getRefundReference());
        self::assertNull($commande->getCancelledAt());
        self::assertNull($commande->getCancellationReason());
    }

    #[Test]
    public function lesDatesSontPoseesAussiAvecSansEffets(): void
    {
        $commande = new Order(new User());
        $sansEffets = [OrderContext::SANS_EFFETS => true];

        $commande->setMarking(OrderStatus::Shipped, $sansEffets + [OrderContext::EXPEDITION => new DonneesExpedition(Transporteur::Pianissimo, 'PN-AAAA-BBBB-CCCC')]);
        $commande->setMarking(OrderStatus::Refunded, $sansEffets + [OrderContext::REMBOURSEMENT => new Remboursement('DEMO-RB-x', 0)]);
        $commande->setMarking(OrderStatus::Cancelled, $sansEffets + [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Expiration]);

        self::assertNotNull($commande->getShippedAt(), 'Date d\'expédition attendue même sans effets.');
        self::assertNotNull($commande->getRefundedAt(), 'Date de remboursement attendue même sans effets.');
        self::assertNotNull($commande->getCancelledAt(), 'Date d\'annulation attendue même sans effets.');
    }
}
