<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Résultat d'une demande de remboursement.
 */
enum RefundOutcome
{
    /** Passerelle sollicitée, transition `refund` appliquée. */
    case Refunded;
    /** La commande n'était plus remboursable (déjà remboursée, annulée...). */
    case AlreadyProcessed;
    /** La passerelle a refusé : aucune modification. */
    case GatewayRefused;
}
