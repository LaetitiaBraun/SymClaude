<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Demande de lien de réinitialisation : seule l'adresse email est demandée.
 */
final class PasswordResetRequestData
{
    #[Assert\NotBlank(message: 'email.obligatoire')]
    #[Assert\Email(message: 'email.invalide')]
    #[Assert\Length(max: 180)]
    public ?string $email = null;
}
