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
    // Un seul message par champ : le mode strict (RFC) n'est évalué que si le mode HTML5 a passé. HTML5 laisse
    // passer « a..b@ », « .a@ » et « a.@ », que `Symfony\Component\Mime\Address` refuserait ensuite (erreur 500).
    #[Assert\Sequentially([
        new Assert\Email(message: 'email.invalide', mode: Assert\Email::VALIDATION_MODE_HTML5),
        new Assert\Email(message: 'email.invalide', mode: Assert\Email::VALIDATION_MODE_STRICT),
    ])]
    #[Assert\Length(max: 180)]
    public ?string $email = null;
}
