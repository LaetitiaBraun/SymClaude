<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Validation de commande refusée (panier vide, panier modifié, email non confirmé…). Le message est affichable tel quel.
 */
final class CommandeException extends \DomainException
{
}
