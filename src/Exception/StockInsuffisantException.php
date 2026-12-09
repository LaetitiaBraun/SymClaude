<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Le stock ne permet plus d'honorer une ligne de la commande au moment du paiement.
 * Levée dans la transaction de `pay` : elle l'annule entièrement. `$affichable` (clé `paiement.erreur.stock_insuffisant`)
 * est traduisible ; `getMessage()` garde une phrase technique en français.
 */
final class StockInsuffisantException extends \DomainException
{
    public readonly TranslatableMessage $affichable;

    public function __construct(public readonly string $productName)
    {
        $this->affichable = new TranslatableMessage('paiement.erreur.stock_insuffisant', ['produit' => $productName]);
        parent::__construct(\sprintf('« %s » vient d’être vendu ou n’est plus disponible en quantité suffisante.', $productName));
    }
}
