<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

use App\Exception\StripeApiException;

/**
 * PaymentIntent lu chez Stripe, réduit aux champs dont le traitement a besoin (ADR 0013 § 4.1). Les montants sont des
 * entiers (centimes) : un montant qui n'en est pas un fait rejeter la réponse, jamais d'arrondi ni de flottant.
 */
final readonly class PaymentIntentStripe
{
    public function __construct(
        public string $id,
        /** `requires_capture` (autorisé), `succeeded` (capturé), `canceled`, … */
        public string $status,
        public int $amount,
        public int $amountCapturable,
        public int $amountReceived,
        public string $currency,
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
        $montant = $donnees['amount'] ?? null;
        $capturable = $donnees['amount_capturable'] ?? 0;
        $recu = $donnees['amount_received'] ?? 0;
        $devise = $donnees['currency'] ?? null;
        $livemode = $donnees['livemode'] ?? null;
        $metadonnees = $donnees['metadata'] ?? [];
        $commande = \is_array($metadonnees) ? ($metadonnees['commande'] ?? null) : null;

        if (!\is_string($id) || !str_starts_with($id, 'pi_') || !\is_string($statut) || !\is_string($devise)
            || !\is_int($montant) || !\is_int($capturable) || !\is_int($recu) || !\is_bool($livemode)) {
            throw new StripeApiException(200);
        }

        return new self($id, $statut, $montant, $capturable, $recu, $devise, \is_string($commande) ? $commande : null, $livemode);
    }
}
