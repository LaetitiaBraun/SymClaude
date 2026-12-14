<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Payment\Passerelle;

/**
 * Conséquences annoncées avant un remboursement (ADR 0007, § 5) : lecture seule, aucune écriture.
 */
class ApercuRemboursement
{
    /**
     * @return list<string> phrases destinées à la page de confirmation
     */
    public function decrire(Order $order): array
    {
        $details = [Passerelle::Stripe === $order->getPaymentGateway()
            ? 'Le remboursement réel est demandé à Stripe (mode test : aucun argent réel ne bouge).'
            : 'Le remboursement est demandé à la passerelle (simulée : aucun mouvement d\'argent).'];

        if (OrderStatus::Paid !== $order->getStatus()) {
            $details[] = 'La commande est expédiée : les pianos ne sont pas remis en stock.';

            return $details;
        }

        $details[] = 'La commande n\'est pas expédiée : les pianos seront remis en stock.';

        $sansProduit = 0;
        foreach ($order->getItems() as $ligne) {
            if (null === $ligne->getProduct()) {
                ++$sansProduit;
            }
        }
        if ($sansProduit > 0) {
            $details[] = \sprintf('%d ligne(s) ne seront pas remises en stock : le piano a été supprimé.', $sansProduit);
        }

        return $details;
    }
}
