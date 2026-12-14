<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

/**
 * Session Checkout créée chez Stripe : identifiant (`cs_…`) et URL de la page de paiement hébergée.
 */
final readonly class SessionCheckout
{
    public function __construct(
        public string $id,
        public string $url,
    ) {
    }
}
