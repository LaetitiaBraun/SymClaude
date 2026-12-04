<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Le stock ne permet plus d'honorer une ligne de la commande au moment du paiement.
 * Levée dans la transaction de `pay` : elle l'annule entièrement. Le message est affichable tel quel.
 */
final class StockInsuffisantException extends \DomainException
{
    public function __construct(public readonly string $productName)
    {
        parent::__construct(\sprintf('« %s » vient d’être vendu ou n’est plus disponible en quantité suffisante.', $productName));
    }
}
