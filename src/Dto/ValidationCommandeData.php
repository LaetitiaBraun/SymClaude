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
        #[Assert\Regex('/^[0-9a-f]{64}$/')]
        public string $empreinte = '',
        #[Assert\NotBlank]
        public string $_token = '',
    ) {
    }
}
