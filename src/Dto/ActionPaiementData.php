<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulaire d'une action de la page de paiement factice : jeton CSRF seul (une route par action).
 */
readonly class ActionPaiementData
{
    public function __construct(
        #[Assert\NotBlank]
        public string $_token = '',
    ) {
    }
}
