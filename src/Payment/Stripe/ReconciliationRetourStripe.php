<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\StripeApiException;
use App\Repository\OrderRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Réconciliation de la page de retour de Stripe (ADR 0013 § 5, option B) : `success_url` ne prouve rien, donc la
 * session est relue par l'API puis le même traitement idempotent que le webhook est appliqué. Le webhook reste la
 * garantie si l'onglet est fermé.
 *
 * Aucun appel réseau si la commande n'est plus en attente de paiement. Les réconciliations sont limitées par compte
 * (`paiement_retour`, 10 par minute) : au-delà, la page affiche l'état de la commande sans appeler Stripe (pas de 429).
 * Un `session_id` absent, mal formé, inconnu de
 * Stripe ou appartenant à une autre commande est ignoré (aucune transition, aucun effet).
 */
class ReconciliationRetourStripe
{
    /** États renvoyés au gabarit (clés `commande.paiement_termine.<état>`). */
    public const PAYEE = 'payee';
    public const EN_ATTENTE = 'en_attente';
    public const REFUSEE = 'refusee';
    public const AUTRE = 'autre';

    /** Forme d'un identifiant de session Checkout du mode test. */
    public const FORMAT_SESSION = '/^cs_test_[A-Za-z0-9]{1,250}\z/';

    public function __construct(
        private readonly StripeApi $api,
        private readonly TraitementEvenementStripe $traitement,
        private readonly OrderRepository $commandes,
        private readonly LoggerInterface $logger,
        #[Autowire(service: 'limiter.paiement_retour')]
        #[Target('paiement_retour')]
        private readonly RateLimiterFactoryInterface $limiteur,
    ) {
    }

    /**
     * @return string l'un des états de ce service, calculé sur la commande rechargée (l'EntityManager peut avoir été réinitialisé)
     */
    public function reconcilier(Order $order, ?string $sessionId): string
    {
        $id = $order->getId();
        $resultat = null;

        if (OrderStatus::PendingPayment === $order->getStatus() && null !== $sessionId && 1 === preg_match(self::FORMAT_SESSION, $sessionId)
            && $this->limiteur->create($order->getUser()->getId()->toRfc4122())->consume()->isAccepted()) {
            $resultat = $this->traiter($id->toRfc4122(), $sessionId);
        }

        $frais = $this->commandes->find($id) ?? $order;

        return match ($frais->getStatus()) {
            OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Refunded => self::PAYEE,
            OrderStatus::PendingPayment => \in_array($resultat, [ResultatStripe::Differe, ResultatStripe::Libere], true) ? self::REFUSEE : self::EN_ATTENTE,
            default => self::AUTRE,
        };
    }

    private function traiter(string $commande, string $sessionId): ?ResultatStripe
    {
        try {
            $session = $this->api->lireSession($sessionId);
            if ($session->livemode || $session->commande !== $commande || 'complete' !== $session->status || null === $session->paymentIntent) {
                return null;
            }

            return $this->traitement->traiterSessionCompletee($commande, $session->paymentIntent);
        } catch (StripeApiException $e) {
            // Stripe injoignable ou session inconnue : la page affiche « en cours de confirmation », le webhook prendra le relais.
            $this->logger->warning('Stripe : réconciliation impossible pour la commande {commande}.', [
                'commande' => $commande,
                'statut_http' => $e->statutHttp,
                'exception' => $e::class,
            ]);

            return null;
        }
    }
}
