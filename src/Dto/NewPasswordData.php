<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\MotDePasseRobuste;

/**
 * Nouveau mot de passe saisi lors d'une réinitialisation (mêmes règles qu'à l'inscription).
 */
final class NewPasswordData
{
    #[MotDePasseRobuste]
    public ?string $plainPassword = null;
}
