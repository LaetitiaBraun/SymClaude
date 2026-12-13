<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Enum\MotifAnnulation;

/**
 * Emails d'avancement d'une commande : expédition, remboursement, annulation (ADR 0012 § 4).
 * Les lignes viennent du snapshot de la commande. Langue, lien et envoi : voir AbstractOrderMailer.
 */
class OrderStatusMailer extends AbstractOrderMailer
{
    /** Délai de livraison simulé, à compter de la date d'expédition (ADR 0012 § 2). */
    public const JOURS_DE_LIVRAISON = 5;

    public function expedition(Order $order): void
    {
        $expedieLe = $order->getShippedAt();
        if (null === $expedieLe || null === $order->getTrackingNumber() || null === $order->getCarrier()) {
            throw new \LogicException('L\'email d\'expédition exige une commande expédiée (date, transporteur, numéro de suivi).');
        }

        $this->envoyerEmail($order, 'commande_expediee.sujet', 'commande_expediee', [
            'livraisonEstimee' => $expedieLe->modify('+'.self::JOURS_DE_LIVRAISON.' days'),
        ]);
    }

    /**
     * Le montant remboursé est le total de la commande (remboursement toujours total, ADR 0012 § 3).
     */
    public function remboursement(Order $order): void
    {
        if (null === $order->getRefundReference()) {
            throw new \LogicException('L\'email de remboursement exige une commande remboursée (référence).');
        }

        $this->envoyerEmail($order, 'commande_remboursee.sujet', 'commande_remboursee', [
            'montantEnCentimes' => $order->getTotalInCents(),
        ]);
    }

    /**
     * Aucun email quand la cliente annule elle-même : l'appelant filtre, mais la règle est aussi tenue ici.
     */
    public function annulation(Order $order): void
    {
        $motif = $order->getCancellationReason();
        if (null === $motif) {
            throw new \LogicException('L\'email d\'annulation exige un motif d\'annulation.');
        }
        if (MotifAnnulation::Cliente === $motif) {
            return;
        }

        $this->envoyerEmail($order, 'commande_annulee.sujet', 'commande_annulee', ['motif' => $motif]);
    }
}
