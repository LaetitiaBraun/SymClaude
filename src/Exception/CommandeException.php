<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Validation de commande refusée (panier vide, panier modifié, email non confirmé…).
 *
 * `$affichable` (clé et paramètres du domaine `messages`) est traduit par le contrôleur dans la langue de la
 * requête ; `getMessage()` garde une phrase technique, en français, pour les journaux.
 */
final class CommandeException extends \DomainException
{
    public function __construct(
        public readonly TranslatableMessage $affichable,
        string $message,
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
