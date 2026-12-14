<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Exception\PaiementIndisponibleException;
use App\Exception\QuotaDemoDepasseException;
use App\Payment\PaymentGatewayInterface;

/**
 * Démarrage du paiement d'une commande payable, à la demande de la cliente (bouton « Payer », ADR 0013 § 2).
 *
 * Contrôle d'abord le quota de la démo, sans verrou durable : un message immédiat vaut mieux qu'un refus après le
 * paiement (le contrôle définitif reste celui de `pay`, sous verrou). Puis demande l'adresse de paiement à la passerelle.
 */
class DemarragePaiementService
{
    public function __construct(
        private readonly QuotaDemoService $quota,
        private readonly PaymentGatewayInterface $passerelle,
    ) {
    }

    /**
     * @return string adresse de redirection, déjà validée par la passerelle composite
     *
     * @throws QuotaDemoDepasseException
     * @throws PaiementIndisponibleException
     */
    public function demarrer(Order $order): string
    {
        $exemplaires = 0;
        foreach ($order->getItems() as $item) {
            $exemplaires += $item->getQuantity();
        }
        $this->quota->verifierPaiement($order->getUser(), $order->getId(), $exemplaires);

        return $this->passerelle->startPayment($order);
    }
}
