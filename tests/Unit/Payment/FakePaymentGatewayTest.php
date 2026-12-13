<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Payment\FakePaymentGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(FakePaymentGateway::class)]
final class FakePaymentGatewayTest extends TestCase
{
    #[Test]
    public function laPasserelleRenvoieLUrlDeLaPageDePaiementAvecLUuidDeLaCommande(): void
    {
        $commande = new Order(new User());
        $generateur = $this->createMock(UrlGeneratorInterface::class);
        $generateur->expects(self::once())
            ->method('generate')
            ->with('app_paiement', ['id' => $commande->getId()->toRfc4122()])
            ->willReturn('/paiement/'.$commande->getId()->toRfc4122());

        $url = (new FakePaymentGateway($generateur))->startPayment($commande);

        self::assertSame('/paiement/'.$commande->getId()->toRfc4122(), $url, 'L\'URL doit venir du générateur de routes.');
    }

    #[Test]
    public function leRemboursementEstIntegralEtSaReferenceEstStable(): void
    {
        $commande = new Order(new User());
        $commande->addItem((new Product())->setName('Piano')->setPriceInCents(1234567), 2);
        $passerelle = new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class));

        $premier = $passerelle->refund($commande);
        $second = $passerelle->refund($commande);

        self::assertSame(2469134, $premier->montantEnCentimes, 'Le montant remboursé doit être le total de la commande.');
        self::assertSame('SIMU-RB-'.$commande->getId()->toRfc4122(), $premier->reference);
        self::assertEquals($premier, $second, 'Idempotence : même commande, même remboursement.');
    }
}
