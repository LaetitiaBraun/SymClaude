<?php

declare(strict_types=1);

namespace App\Workflow;

/**
 * Noms des transitions du workflow `order_process` (ADR 0006).
 */
final class OrderTransition
{
    public const CHECKOUT = 'checkout';
    public const PAY = 'pay';
    public const CANCEL = 'cancel';
    public const SHIP = 'ship';
    public const REFUND = 'refund';

    private function __construct()
    {
    }
}
