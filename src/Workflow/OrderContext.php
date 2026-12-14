<?php

declare(strict_types=1);

namespace App\Workflow;

/**
 * Clés du contexte passé à `WorkflowInterface::apply()` pour le workflow `order_process`.
 */
final class OrderContext
{
    /**
     * Les fabriques de démo et de test posent l'état sans effets de bord (ni décrément du stock,
     * ni passerelle, ni email), car elles fixent elles-mêmes les stocks.
     */
    public const SANS_EFFETS = 'sans_effets';

    /** `DonneesExpedition` : transporteur et numéro de suivi, lus par setMarking(Shipped) (ADR 0012 § 2). */
    public const EXPEDITION = 'expedition';

    /** `App\Payment\Remboursement` : lu par setMarking(Refunded) (ADR 0012 § 3). */
    public const REMBOURSEMENT = 'remboursement';

    /** `App\Enum\MotifAnnulation` : obligatoire pour la transition `cancel` (ADR 0012 § 4). */
    public const MOTIF_ANNULATION = 'motif_annulation';

    /**
     * `App\Payment\PaiementAutorise` : passerelle, référence et montant du paiement, lu par setMarking(Paid) (ADR 0013 § 6)
     * et par l'écouteur de capture (`completed.pay`).
     */
    public const PAIEMENT = 'paiement';

    private function __construct()
    {
    }
}
