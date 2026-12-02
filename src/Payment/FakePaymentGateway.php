<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Passerelle factice : renvoie la page de paiement simulée (`FakePaymentController`).
 */
#[AsAlias(PaymentGatewayInterface::class)]
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function startPayment(Order $order): string
    {
        return $this->urlGenerator->generate('app_paiement', ['id' => $order->getId()->toRfc4122()]);
    }
}
