<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Passerelle de paiement (ADR 0013 § 6). Les valeurs sont celles de `PAYMENT_GATEWAY` et de la colonne
 * `customer_order.payment_gateway`. `Passerelle::from()` lève une `\ValueError` pour une valeur inconnue.
 */
enum Passerelle: string
{
    case Simulee = 'fake';
    case Stripe = 'stripe';
}
