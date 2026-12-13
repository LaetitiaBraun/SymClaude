<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Remboursement accepté par la passerelle : référence de la passerelle et montant en centimes.
 */
final readonly class Remboursement
{
    public function __construct(
        public string $reference,
        public int $montantEnCentimes,
    ) {
    }
}
