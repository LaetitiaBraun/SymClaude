<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Opération de panier refusée (produit indisponible, quantité invalide).
 *
 * `$affichable` (clé du domaine `messages`) est traduit par le composant Live dans la langue de la requête ;
 * `getMessage()` garde une phrase technique, en français, pour les journaux.
 */
final class PanierException extends \DomainException
{
    public function __construct(public readonly TranslatableMessage $affichable, string $message)
    {
        parent::__construct($message);
    }
}
