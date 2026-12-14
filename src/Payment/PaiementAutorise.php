<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Paiement autorisé par une passerelle : passerelle, référence (`pi_…` pour Stripe) et montant en centimes.
 * Porté par le contexte de la transition `pay` à partir du lot 2 de l'ADR 0013.
 */
final readonly class PaiementAutorise
{
    public function __construct(
        public Passerelle $passerelle,
        public string $reference,
        public int $montantEnCentimes,
    ) {
    }
}
