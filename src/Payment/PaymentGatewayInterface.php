<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Passerelle de paiement : les contrôleurs ne connaissent que ce contrat.
 *
 * Implémentation par défaut : {@see FakePaymentGateway} (simulation interne).
 * Extension prévue : une implémentation Stripe Test Mode, qui créerait la session de paiement
 * ici et appliquerait la transition `pay` depuis un webhook (composant Symfony Webhook),
 * en passant par `App\Workflow\OrderTransitioner` comme le fait la simulation.
 */
interface PaymentGatewayInterface
{
    /**
     * Démarre le paiement d'une commande « en attente de paiement ».
     *
     * @return string URL vers laquelle rediriger la cliente (page de paiement)
     */
    public function startPayment(Order $order): string;
}
