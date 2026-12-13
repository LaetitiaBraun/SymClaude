<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Exception\RemboursementRefuseException;

/**
 * Passerelle de paiement : les contrôleurs ne connaissent que ce contrat.
 *
 * Implémentation par défaut : {@see FakePaymentGateway} (simulation interne).
 * Extension prévue : une implémentation Stripe Test Mode, qui créerait la session de paiement
 * ici et appliquerait la transition `pay` depuis un webhook (composant Symfony Webhook),
 * en passant par `App\Workflow\OrderTransitioner` comme le fait la simulation.
 *
 * Choix de la passerelle : l'alias de ce contrat pointe aujourd'hui vers FakePaymentGateway
 * (autowiring, une seule implémentation). Une future passerelle prendra l'alias ; la variable
 * d'environnement `PAYMENT_GATEWAY` (`fake` par défaut) devra alors changer de valeur, ce qui
 * désactive les routes du paiement simulé (condition `passerelle_simulee`).
 */
interface PaymentGatewayInterface
{
    /**
     * Démarre le paiement d'une commande « en attente de paiement ».
     *
     * L'URL renvoyée est utilisée telle quelle pour une redirection : elle doit être interne à
     * l'application ou appartenir au domaine de la passerelle. Une passerelle externe devra
     * valider l'hôte de l'URL contre une liste blanche avant de la renvoyer (redirection ouverte).
     *
     * @return string URL vers laquelle rediriger la cliente (page de paiement)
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
