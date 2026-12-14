<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

use App\Entity\Order;
use App\Exception\PaiementIndisponibleException;
use App\Exception\StripeApiException;
use App\Payment\PaymentGatewayInterface;
use App\Payment\Remboursement;
use Psr\Log\LoggerInterface;

/**
 * Passerelle Stripe en mode test (ADR 0013) : page de paiement hébergée (Checkout), autorisation seule
 * (capture manuelle, faite au lot 2 après le contrôle du stock et du quota).
 *
 * Une session par appel, sans stockage : les sessions abandonnées expirent chez Stripe (1 heure).
 * Le remboursement réel arrive au lot 3.
 */
final class StripePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(
        private readonly StripeApi $api,
        private readonly ParametresCheckout $parametres,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function startPayment(Order $order): string
    {
        $parametres = $this->parametres->construire($order);

        try {
            $session = $this->api->creerSessionCheckout($parametres, 'checkout-'.$order->getId()->toRfc4122().'-'.bin2hex(random_bytes(8)));
        } catch (StripeApiException $e) {
            // Ni corps de réponse, ni donnée de la cliente : l'UUID de la commande, le statut et le code Stripe seulement.
            $this->logger->warning('Stripe : création de la session de paiement impossible.', [
                'commande' => $order->getId()->toRfc4122(),
                'statut_http' => $e->statutHttp,
                'code_stripe' => $e->codeStripe,
                'exception' => $e::class,
            ]);

            throw new PaiementIndisponibleException($e);
        }

        return $session->url;
    }

    public function refund(Order $order): Remboursement
    {
        throw new \LogicException('Le remboursement par Stripe arrive au lot 3 de l\'ADR 0013.');
    }
}
