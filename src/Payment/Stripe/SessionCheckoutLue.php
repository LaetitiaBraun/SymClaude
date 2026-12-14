<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

use App\Exception\StripeApiException;

/**
 * Session Checkout relue chez Stripe (page de retour, ADR 0013 § 5). Le champ `payment_status` n'est volontairement
 * pas conservé : pour une session à capture manuelle, la décision ne s'y fie pas (le PaymentIntent fait foi).
 */
final readonly class SessionCheckoutLue
{
    public function __construct(
        public string $id,
        /** `open`, `complete` ou `expired`. */
        public string $status,
        public ?string $paymentIntent,
        public ?string $commande,
        public bool $livemode,
    ) {
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @throws StripeApiException réponse qui n'a pas la forme attendue
     */
    public static function depuis(array $donnees): self
    {
        $id = $donnees['id'] ?? null;
        $statut = $donnees['status'] ?? null;
        $intent = $donnees['payment_intent'] ?? null;
        $livemode = $donnees['livemode'] ?? null;
        $metadonnees = $donnees['metadata'] ?? [];
        $commande = \is_array($metadonnees) ? ($metadonnees['commande'] ?? null) : null;

        if (!\is_string($id) || !str_starts_with($id, 'cs_') || !\is_string($statut) || !\is_bool($livemode)
            || (null !== $intent && !\is_string($intent))) {
            throw new StripeApiException(200);
        }

        return new self($id, $statut, $intent, \is_string($commande) ? $commande : null, $livemode);
    }
}
