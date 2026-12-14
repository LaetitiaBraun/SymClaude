<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

use App\Entity\Order;
use App\Enum\PaymentOutcome;
use App\Exception\StripeApiException;
use App\Payment\PaiementAutorise;
use App\Payment\Passerelle;
use App\Repository\OrderRepository;
use App\Service\OrderPaymentService;
use Psr\Log\LoggerInterface;
use Symfony\Component\RemoteEvent\Attribute\AsRemoteEventConsumer;
use Symfony\Component\RemoteEvent\Consumer\ConsumerInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Uid\Uuid;

/**
 * Traitement des paiements Stripe (ADR 0013 § 4 et § 4.1), appelé par le consommateur de webhooks et par la page de
 * retour (réconciliation, § 5) : même chemin, idempotent.
 *
 * La charge utile signée n'est qu'un signal : le PaymentIntent est relu par l'API et contrôlé strictement (devise,
 * métadonnée, montant en centimes entiers) avant la transition `pay`, appliquée par OrderTransitioner sous verrou.
 * La capture a lieu dans cette transaction ({@see \App\EventSubscriber\OrderCaptureSubscriber}).
 * Journaux : UUID de commande, identifiants Stripe et statuts seulement, jamais de donnée de la cliente.
 */
#[AsRemoteEventConsumer('stripe')]
final class TraitementEvenementStripe implements ConsumerInterface
{
    public function __construct(
        private readonly StripeApi $api,
        private readonly OrderPaymentService $paiement,
        private readonly OrderRepository $commandes,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @throws StripeApiException lecture du PaymentIntent impossible : Messenger rejoue le message, ou Stripe renvoie l'événement
     */
    public function consume(RemoteEvent $event): void
    {
        $charge = $event->getPayload();

        match ($event->getName()) {
            'checkout.session.completed' => $this->traiterSessionCompletee(
                \is_string($charge['commande'] ?? null) ? $charge['commande'] : '',
                \is_string($charge['payment_intent'] ?? null) ? $charge['payment_intent'] : '',
            ),
            // La commande reste payable : l'expiration à 24 h (app:commandes:expirer) s'en charge.
            'checkout.session.expired' => $this->logger->info('Stripe : session de paiement expirée pour la commande {commande}.', [
                'commande' => \is_string($charge['commande'] ?? null) ? $charge['commande'] : null,
                'evenement' => $event->getId(),
            ]),
            // Échec d'un remboursement (ADR 0013 § 4, amendement du lot 3) : `refund.failed`, ou la mise à jour d'un
            // remboursement dont le statut est `failed`. Journal seulement : la commande reste `refunded`.
            'refund.failed' => $this->remboursementEchoue($event),
            'charge.refund.updated', 'refund.updated' => 'failed' === ($charge['statut'] ?? null) ? $this->remboursementEchoue($event) : null,
            default => null, // Événement non écouté : accepté (202) et ignoré.
        };
    }

    /**
     * Un remboursement a échoué chez Stripe alors que la commande est déjà `refunded` (ADR 0012 § 3 : « remboursement
     * émis ») : aucune transition, l'argent est à rendre à la main depuis le tableau de bord Stripe. Journal
     * `critical` avec l'UUID de commande et les identifiants Stripe seulement.
     */
    private function remboursementEchoue(RemoteEvent $event): void
    {
        $charge = $event->getPayload();

        $this->logger->critical('Stripe : le remboursement {remboursement} (commande {commande}, paiement {paiement}) a échoué, à traiter à la main.', [
            'remboursement' => \is_string($charge['objet'] ?? null) ? $charge['objet'] : null,
            'commande' => \is_string($charge['commande'] ?? null) ? $charge['commande'] : null,
            'paiement' => \is_string($charge['payment_intent'] ?? null) ? $charge['payment_intent'] : null,
            'evenement' => $event->getId(),
        ]);
    }

    /**
     * Traite une session Checkout terminée dont l'autorisation est identifiée par `$paymentIntent` (ADR 0013 § 4.1).
     *
     * @throws StripeApiException lecture du PaymentIntent impossible
     */
    public function traiterSessionCompletee(string $commande, string $paymentIntent): ResultatStripe
    {
        if (!Uuid::isValid($commande) || 1 !== preg_match('/^pi_[A-Za-z0-9_]{1,250}\z/', $paymentIntent)) {
            $this->logger->warning('Stripe : événement sans commande ou sans PaymentIntent valides.');

            return ResultatStripe::Ignore;
        }

        $order = $this->commandes->find(Uuid::fromString($commande));
        if (null === $order) {
            $this->logger->warning('Stripe : commande {commande} introuvable.', ['commande' => $commande]);

            return ResultatStripe::Ignore;
        }

        $intent = $this->api->lirePaymentIntent($paymentIntent);
        $total = $order->getTotalInCents();

        if ($intent->livemode) {
            $this->logger->critical('Stripe : PaymentIntent du mode réel refusé ({paiement}).', ['paiement' => $intent->id]);

            return ResultatStripe::Ignore;
        }

        // Contrôles stricts : devise, commande, montant (entiers). Un écart libère l'autorisation sans transition.
        if ('eur' !== $intent->currency || $intent->commande !== $commande || $intent->amount !== $total) {
            $this->logger->critical('Stripe : PaymentIntent {paiement} incohérent avec la commande {commande} (montant, devise ou métadonnée).', [
                'paiement' => $intent->id,
                'commande' => $commande,
            ]);

            return $this->liberer($intent, $commande);
        }

        $dejaCapture = false;
        if ('requires_capture' === $intent->status) {
            if ($intent->amountCapturable !== $total) {
                $this->logger->critical('Stripe : montant capturable incohérent pour {paiement} (commande {commande}).', ['paiement' => $intent->id, 'commande' => $commande]);

                return $this->liberer($intent, $commande);
            }
        } elseif ('succeeded' === $intent->status && $intent->amountReceived === $total) {
            // Capture faite lors d'un essai dont la transaction a été annulée : on la considère acquise (§ 4.1, point 7).
            $dejaCapture = true;
        } else {
            $this->logger->info('Stripe : PaymentIntent {paiement} au statut {statut}, rien à faire pour la commande {commande}.', [
                'paiement' => $intent->id,
                'statut' => $intent->status,
                'commande' => $commande,
            ]);

            return ResultatStripe::Ignore;
        }

        $resultat = $this->paiement->payer($order, new PaiementAutorise(Passerelle::Stripe, $intent->id, $total, $dejaCapture));

        return match ($resultat) {
            PaymentOutcome::Paid => ResultatStripe::Paye,
            PaymentOutcome::AlreadyProcessed => $this->dejaTraite($order, $intent, $commande),
            PaymentOutcome::OutOfStock => $this->liberer($intent, $commande),
            PaymentOutcome::QuotaExceeded => $this->quotaDepasse($intent, $commande),
            PaymentOutcome::CaptureRefused => $this->captureRefusee($commande),
            PaymentOutcome::CaptureIncertaine => $this->captureIncertaine($intent, $commande),
        };
    }

    private function dejaTraite(Order $order, PaymentIntentStripe $intent, string $commande): ResultatStripe
    {
        // Rejeu du même événement : la commande est payée avec ce PaymentIntent, rien à faire.
        if ($order->getPaymentReference() === $intent->id) {
            return ResultatStripe::DejaPaye;
        }

        // Commande annulée, expirée ou payée par une autre session : l'autorisation n'a plus d'objet.
        return $this->liberer($intent, $commande);
    }

    private function quotaDepasse(PaymentIntentStripe $intent, string $commande): ResultatStripe
    {
        $this->logger->info('Stripe : quota de la démo dépassé pour la commande {commande}, autorisation libérée.', ['commande' => $commande]);
        $this->liberer($intent, $commande);

        return ResultatStripe::Differe;
    }

    /**
     * Issue de la capture inconnue (réseau, délai, 429, 5xx) : la transaction est annulée, mais Stripe a pu capturer.
     * Le PaymentIntent est relu ; capturé pour le total, le `pay` est rejoué avec `dejaCapture` (même chemin que le
     * rejeu du § 4.1, point 7). Si la relecture échoue à son tour, l'exception remonte : Messenger rejoue le message
     * (en synchrone, le 500 fait renvoyer l'événement par Stripe, et la page de retour affiche « en cours »).
     *
     * @throws StripeApiException relecture impossible
     */
    private function captureIncertaine(PaymentIntentStripe $intent, string $commande): ResultatStripe
    {
        $relu = $this->api->lirePaymentIntent($intent->id);
        $order = $this->commandes->find(Uuid::fromString($commande)); // EntityManager réinitialisé après l'annulation.

        if (null === $order || $relu->livemode || 'succeeded' !== $relu->status || 'eur' !== $relu->currency
            || $relu->commande !== $commande || $relu->amountReceived !== $order->getTotalInCents()) {
            return $this->captureRefusee($commande); // Rien n'a été capturé : la commande reste payable.
        }

        $resultat = $this->paiement->payer($order, new PaiementAutorise(Passerelle::Stripe, $relu->id, $order->getTotalInCents(), true));

        return match ($resultat) {
            PaymentOutcome::Paid => ResultatStripe::Paye,
            PaymentOutcome::AlreadyProcessed => $this->dejaTraite($order, $relu, $commande),
            PaymentOutcome::OutOfStock => $this->liberer($relu, $commande),
            PaymentOutcome::QuotaExceeded => $this->quotaDepasse($relu, $commande),
            // Impossible avec `dejaCapture` (aucune capture tentée) : traité comme un report.
            PaymentOutcome::CaptureRefused, PaymentOutcome::CaptureIncertaine => $this->captureRefusee($commande),
        };
    }

    private function captureRefusee(string $commande): ResultatStripe
    {
        // Déjà journalisé (`error`) par l'écouteur de capture ; la commande reste payable.
        $this->logger->info('Stripe : paiement de la commande {commande} reporté (capture refusée).', ['commande' => $commande]);

        return ResultatStripe::Differe;
    }

    /**
     * Libère l'autorisation (aucun débit, aucun remboursement). Un échec est journalisé sans bloquer : l'autorisation
     * non capturée expire seule chez Stripe (7 jours). Un PaymentIntent déjà capturé (`succeeded`) ne s'annule pas : il
     * est remboursé automatiquement ({@see self::rembourserAutomatiquement()}).
     */
    private function liberer(PaymentIntentStripe $intent, string $commande): ResultatStripe
    {
        $paymentIntent = $intent->id;
        if ('succeeded' === $intent->status) {
            // Argent déjà pris sans commande payée (ADR 0013 § 4.1 et amendement du lot 3) : remboursement automatique,
            // sans aucune transition de la commande (la commande n'est pas ce qui a été encaissé).
            $this->rembourserAutomatiquement($paymentIntent, $commande);

            return ResultatStripe::Libere;
        }

        try {
            $this->api->annulerPaymentIntent($paymentIntent, 'cancel-'.$paymentIntent);
        } catch (StripeApiException $e) {
            $this->logger->error('Stripe : libération de l\'autorisation {paiement} impossible (commande {commande}).', [
                'paiement' => $paymentIntent,
                'commande' => $commande,
                'statut_http' => $e->statutHttp,
                'code_stripe' => $e->codeStripe,
                'exception' => $e::class,
            ]);
        }

        return ResultatStripe::Libere;
    }

    /**
     * Rembourse en totalité un PaymentIntent capturé qu'aucune commande payée ne justifie. Clé `refund-<pi>`, propre au
     * PaymentIntent (un rejeu de l'événement ne rembourse pas deux fois). Un échec est journalisé en `critical` et
     * n'interrompt pas le traitement : l'argent est alors à rendre à la main depuis le tableau de bord Stripe.
     */
    private function rembourserAutomatiquement(string $paymentIntent, string $commande): void
    {
        try {
            $remboursement = $this->api->creerRemboursement($paymentIntent, 'refund-'.$paymentIntent, $commande);
        } catch (StripeApiException $e) {
            $this->logger->critical('Stripe : PaymentIntent {paiement} capturé mais la commande {commande} n\'est pas payée, et le remboursement automatique a échoué : remboursement manuel requis.', [
                'paiement' => $paymentIntent,
                'commande' => $commande,
                'statut_http' => $e->statutHttp,
                'code_stripe' => $e->codeStripe,
                'exception' => $e::class,
            ]);

            return;
        }

        if (!$remboursement->estAccepte()) {
            $this->logger->critical('Stripe : remboursement automatique {remboursement} du PaymentIntent {paiement} au statut {statut} (commande {commande}) : remboursement manuel requis.', [
                'remboursement' => $remboursement->id,
                'paiement' => $paymentIntent,
                'statut' => $remboursement->status,
                'commande' => $commande,
            ]);

            return;
        }

        $this->logger->warning('Stripe : PaymentIntent {paiement} capturé sans commande payée (commande {commande}), remboursé automatiquement ({remboursement}).', [
            'paiement' => $paymentIntent,
            'commande' => $commande,
            'remboursement' => $remboursement->id,
        ]);
    }
}
