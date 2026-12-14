<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

use App\Exception\StripeApiException;

/**
 * Remboursement créé chez Stripe (`re_…`), réduit aux champs utiles (ADR 0013 § 7). Le montant est un entier en
 * centimes : une réponse qui n'a pas la forme attendue est rejetée, jamais interprétée.
 */
final readonly class RemboursementStripe
{
    public function __construct(
        public string $id,
        /** `succeeded`, `pending`, `requires_action`, `failed`, `canceled`. */
        public string $status,
        public int $amount,
    ) {
    }

    /**
     * Accepté : argent rendu ou en cours de retour. `failed`, `canceled` et `requires_action` sont des refus.
     */
    public function estAccepte(): bool
    {
        return 'succeeded' === $this->status || 'pending' === $this->status;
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

        if (!\is_string($id) || 1 !== preg_match('/^(?:re|pyr)_[A-Za-z0-9_]{1,250}\z/', $id) || !\is_string($statut) || !\is_int($montant)) {
            throw new StripeApiException(200);
        }

        return new self($id, $statut, $montant);
    }
}
