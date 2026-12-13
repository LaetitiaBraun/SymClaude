<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Formulaire d'annulation d'une commande par la cliente : jeton CSRF seul.
 */
readonly class AnnulationCommandeData
{
    public function __construct(
        // Pas de NotBlank : un jeton absent ou vide est traité comme un jeton faux par le contrôleur (flash + 303), jamais en 422.
        public string $_token = '',
    ) {
    }
}
