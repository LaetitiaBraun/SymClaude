<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Formulaire d'une action de la page de paiement factice : jeton CSRF seul (une route par action).
 */
readonly class ActionPaiementData
{
    public function __construct(
        // Pas de NotBlank : un jeton absent ou vide est traité comme un jeton faux par le contrôleur (flash + 303), jamais en 422.
        public string $_token = '',
    ) {
    }
}
