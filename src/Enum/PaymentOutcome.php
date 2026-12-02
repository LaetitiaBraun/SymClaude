<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Résultat d'une tentative de paiement réussi côté passerelle.
 */
enum PaymentOutcome
{
    /** Transition `pay` appliquée. */
    case Paid;
    /** La commande n'était plus en attente de paiement (double clic, autre onglet). */
    case AlreadyProcessed;
    /** Stock insuffisant : paiement annulé, commande annulée. */
    case OutOfStock;
}
