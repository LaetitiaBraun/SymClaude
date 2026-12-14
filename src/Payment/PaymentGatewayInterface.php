<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Exception\PaiementIndisponibleException;
use App\Exception\RemboursementRefuseException;

/**
 * Passerelle de paiement : les contrôleurs ne connaissent que ce contrat.
 *
 * Implémentations : {@see FakePaymentGateway} (simulation interne, par défaut) et
 * {@see Stripe\StripePaymentGateway} (Stripe Checkout en mode test, ADR 0013). L'alias de ce contrat pointe vers
 * {@see PasserelleDePaiement}, qui délègue à la passerelle active (`PAYMENT_GATEWAY`) pour démarrer un paiement et
 * à celle qui a encaissé la commande pour la rembourser : les contrôleurs ne changent pas à la bascule.
 */
interface PaymentGatewayInterface
{
    /**
     * Démarre le paiement d'une commande « en attente de paiement ».
     *
     * L'URL renvoyée est utilisée telle quelle pour une redirection : elle doit être interne à
     * l'application ou appartenir au domaine de la passerelle ; {@see PasserelleDePaiement} la valide contre une
     * liste blanche d'hôtes (`app.paiement.hotes_autorises`) avant de la renvoyer (redirection ouverte, point B4).
     *
     * Appelée uniquement depuis une action POST : avec une passerelle externe, chaque appel crée une session de paiement.
     *
     * @return string URL vers laquelle rediriger la cliente (page de paiement)
     *
     * @throws PaiementIndisponibleException si la passerelle ne peut pas démarrer le paiement
     */
    public function startPayment(Order $order): string;

    /**
     * Rembourse intégralement une commande payée (montant : Order::getTotalInCents()).
     *
     * Doit être idempotent par commande : un second appel pour la même commande ne rembourse pas deux fois
     * (clé d'idempotence « refund-<uuid> » côté Stripe).
     *
     * @throws RemboursementRefuseException si la passerelle refuse (message traduisible, sans détail technique)
     */
    public function refund(Order $order): Remboursement;
}
