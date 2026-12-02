<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Demande de lien de réinitialisation : seule l'adresse email est demandée.
 */
final class PasswordResetRequestData
{
    #[Assert\NotBlank(message: 'Veuillez saisir votre adresse email.')]
    #[Assert\Email(message: "Cette adresse email n'est pas valide.")]
    #[Assert\Length(max: 180)]
    public ?string $email = null;
}
