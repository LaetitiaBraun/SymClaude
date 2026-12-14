<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

use App\Entity\Order;
use App\Exception\PaiementIndisponibleException;
use App\Exception\RemboursementRefuseException;
use App\Exception\StripeApiException;
use App\Payment\Passerelle;
use App\Payment\PaymentGatewayInterface;
use App\Payment\Remboursement;
use Psr\Log\LoggerInterface;

/**
 * Passerelle Stripe en mode test (ADR 0013) : page de paiement hébergée (Checkout), autorisation seule
 * (capture manuelle, faite au lot 2 après le contrôle du stock et du quota).
 *
 * Une session par appel, sans stockage : les sessions abandonnées expirent chez Stripe (1 heure).
 * Remboursement total du PaymentIntent encaissé (ADR 0013 § 7), sous le verrou d'OrderTransitioner.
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

    /**
     * `POST /v1/refunds` sur le PaymentIntent de la commande, clé `refund-<uuid de commande>` : l'administratrice peut
     * recommencer après un refus ou une issue incertaine sans risque de double remboursement (24 h).
     *
     * Issue incertaine (réseau, délai, 429, 5xx après les essais) : refus propre, la transaction est annulée et la
     * commande reste payée ou expédiée ; l'argent a pu être rendu chez Stripe, le nouvel essai le retrouve par la clé.
     */
    public function refund(Order $order): Remboursement
    {
        $reference = $order->getPaymentReference();
        if (Passerelle::Stripe !== $order->getPaymentGateway() || null === $reference) {
            // Jamais atteint par l'aiguillage ; protège d'un appel direct sur une commande qui n'a pas été encaissée ici.
            throw new RemboursementRefuseException('Cette commande n\'a pas été payée par Stripe.');
        }

        $commande = $order->getId()->toRfc4122();

        // Une référence mal formée ferait lever une InvalidArgumentException à StripeApi (erreur 500) : refus propre,
        // sans aucun appel réseau.
        if (1 !== preg_match('/^pi_[A-Za-z0-9_]{1,250}\z/', $reference)) {
            $this->logger->warning('Stripe : référence de paiement de la commande {commande} mal formée.', [
                'commande' => $commande,
            ]);

            throw new RemboursementRefuseException('La référence de paiement de cette commande est invalide.');
        }

        try {
            $remboursement = $this->api->creerRemboursement($reference, 'refund-'.$commande, $commande);
        } catch (StripeApiException $e) {
            $this->logger->warning('Stripe : remboursement de la commande {commande} impossible.', [
                'commande' => $commande,
                'paiement' => $reference,
                'statut_http' => $e->statutHttp,
                'code_stripe' => $e->codeStripe,
                'incertain' => $e->estIncertaine(),
                'exception' => $e::class,
            ]);

            throw new RemboursementRefuseException('Stripe n\'a pas pu rembourser cette commande.', 0, $e);
        }

        if (!$remboursement->estAccepte()) {
            $this->logger->warning('Stripe : remboursement {remboursement} de la commande {commande} au statut {statut}.', [
                'commande' => $commande,
                'remboursement' => $remboursement->id,
                'statut' => $remboursement->status,
            ]);

            throw new RemboursementRefuseException('Stripe a refusé le remboursement.');
        }

        return new Remboursement($remboursement->id, $remboursement->amount);
    }
}
