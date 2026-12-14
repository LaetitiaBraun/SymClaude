<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulaire de validation de commande : empreinte du panier affiché et jeton CSRF.
 */
readonly class ValidationCommandeData
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex('/^[0-9a-f]{64}\z/')]
        public string $empreinte = '',
        // Pas de NotBlank : un jeton absent ou vide est traité comme un jeton faux par le contrôleur (flash + 303), jamais en 422.
        public string $_token = '',
    ) {
    }
}
