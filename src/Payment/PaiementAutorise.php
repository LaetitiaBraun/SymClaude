<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Paiement autorisé par une passerelle : passerelle, référence (`pi_…` pour Stripe) et montant en centimes.
 * Porté par le contexte de la transition `pay` (clé `OrderContext::PAIEMENT`, ADR 0013 lot 2).
 */
final readonly class PaiementAutorise
{
    public function __construct(
        public Passerelle $passerelle,
        public string $reference,
        public int $montantEnCentimes,
        /** Stripe : l'autorisation est déjà capturée (rejeu après une transaction annulée), inutile de capturer (ADR 0013 § 4.1, point 7). */
        public bool $dejaCapture = false,
    ) {
    }
}
