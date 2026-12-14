<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Exception\CaptureRefuseeException;
use App\Exception\StripeApiException;
use App\Payment\PaiementAutorise;
use App\Payment\Passerelle;
use App\Payment\Stripe\StripeApi;
use App\Workflow\OrderContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Capture de l'autorisation Stripe pendant la transition `pay` (ADR 0013 § 3 et § 4.1), dans la transaction
 * d'OrderTransitioner : priorité 0, donc après le quota (20) et le décrément du stock (10), avant l'email (-10).
 * Une capture refusée annule toute la transaction (aucun stock décrémenté, commande toujours payable). Si l'issue est
 * incertaine (réseau, délai, 429, 5xx), l'exception le signale : l'appelant relit le PaymentIntent et rejoue le `pay`
 * avec `dejaCapture` quand Stripe a bien capturé.
 *
 * Sans effet pour une commande simulée, pour les fabriques (`SANS_EFFETS`) et quand l'autorisation est déjà capturée
 * (rejeu après une transaction annulée).
 */
final class OrderCaptureSubscriber
{
    public function __construct(
        private readonly StripeApi $api,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @throws CaptureRefuseeException
     */
    #[AsEventListener(event: 'workflow.order_process.completed.pay', priority: 0)]
    public function capturer(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        $paiement = $event->getContext()[OrderContext::PAIEMENT] ?? null;
        if (!$order instanceof Order || true === ($event->getContext()[OrderContext::SANS_EFFETS] ?? false)
            || !$paiement instanceof PaiementAutorise || Passerelle::Stripe !== $paiement->passerelle || $paiement->dejaCapture) {
            return;
        }

        $uuid = $order->getId()->toRfc4122();

        // Clé d'idempotence par PaymentIntent (et non par commande) : une seconde session pour la même commande
        // (première abandonnée ou annulée) ne rejoue pas la réponse mise en cache de la première capture.
        try {
            $intent = $this->api->capturerPaymentIntent($paiement->reference, 'capture-'.$paiement->reference);
        } catch (StripeApiException $e) {
            // Refus certain (4xx) ou issue incertaine : l'exception porte la distinction. Ni corps de réponse, ni donnée de la cliente : UUID de commande, statut HTTP et code Stripe.
            $this->logger->error('Stripe : capture du paiement refusée pour la commande {commande}.', [
                'commande' => $uuid,
                'statut_http' => $e->statutHttp,
                'code_stripe' => $e->codeStripe,
                'exception' => $e::class,
            ]);

            throw new CaptureRefuseeException($e, $e->estIncertaine());
        }

        if ('succeeded' !== $intent->status || $intent->amountReceived !== $order->getTotalInCents()) {
            $this->logger->error('Stripe : réponse de capture inattendue pour la commande {commande}.', ['commande' => $uuid]);

            throw new CaptureRefuseeException();
        }
    }
}
