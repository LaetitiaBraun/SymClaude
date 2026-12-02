<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Opération de panier refusée (produit indisponible, quantité invalide). Le message est affichable tel quel.
 */
final class PanierException extends \DomainException
{
}
