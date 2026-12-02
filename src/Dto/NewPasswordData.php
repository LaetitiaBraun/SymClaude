<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Nouveau mot de passe saisi lors d'une réinitialisation (mêmes règles qu'à l'inscription).
 */
final class NewPasswordData
{
    #[Assert\NotBlank(message: 'Veuillez saisir un mot de passe.')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.')]
    #[Assert\PasswordStrength(message: 'Ce mot de passe est trop faible : mélangez majuscules, minuscules, chiffres et symboles.')]
    public ?string $plainPassword = null;
}
