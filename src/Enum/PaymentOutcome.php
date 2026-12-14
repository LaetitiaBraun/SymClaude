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
    /** Quota d'exemplaires de la démo dépassé : paiement refusé, la commande reste en attente de paiement. */
    case QuotaExceeded;
    /** La passerelle n'a pas capturé l'autorisation : transaction annulée, la commande reste en attente de paiement. */
    case CaptureRefused;
    /** L'issue de la capture est inconnue (réseau, délai, 5xx) : transaction annulée, le PaymentIntent doit être relu. */
    case CaptureIncertaine;
}
