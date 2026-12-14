<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * La passerelle n'a pas capturé l'autorisation (refus, délai, réponse inattendue) pendant la transition `pay`
 * (ADR 0013 § 4.1). Annule la transaction : la commande reste en attente de paiement. Le message ne contient aucun
 * détail de la réponse de Stripe.
 *
 * `$incertaine` : l'issue de la capture est inconnue (réseau, délai, 429, 5xx) ; l'autorisation a pu être capturée chez
 * Stripe, le PaymentIntent doit être relu après l'annulation de la transaction.
 */
final class CaptureRefuseeException extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null, public readonly bool $incertaine = false)
    {
        parent::__construct('La capture du paiement a été refusée.', 0, $previous);
    }
}
