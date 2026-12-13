<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;

/**
 * Email de confirmation d'une commande payée. Les lignes viennent du snapshot de la commande.
 * Langue, lien et envoi : voir AbstractOrderMailer.
 */
class OrderConfirmationMailer extends AbstractOrderMailer
{
    public function send(Order $order): void
    {
        $this->envoyerEmail($order, 'commande_confirmation.sujet', 'commande_confirmation');
    }
}
