<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * La passerelle ne peut pas démarrer le paiement (service injoignable, montant hors plafond) : la commande reste
 * payable plus tard. `$affichable` (clé `commande.flash.paiement_indisponible`) est traduit par l'appelant ;
 * `getMessage()` ne contient aucun détail technique (jamais de corps de réponse ni de donnée de la cliente).
 */
final class PaiementIndisponibleException extends \RuntimeException
{
    public readonly TranslatableMessage $affichable;

    public function __construct(?\Throwable $previous = null)
    {
        $this->affichable = new TranslatableMessage('commande.flash.paiement_indisponible');
        parent::__construct('Le paiement ne peut pas être démarré pour le moment.', 0, $previous);
    }
}
