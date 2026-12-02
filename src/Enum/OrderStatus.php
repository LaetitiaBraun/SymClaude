<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * États d'une commande ; les valeurs sont les noms de places du workflow `order_process`.
 * Aucune logique de transition ici : elle relève du workflow.
 */
enum OrderStatus: string
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
}
