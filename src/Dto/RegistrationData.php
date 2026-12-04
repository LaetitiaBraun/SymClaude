<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'inscription. Classe mutable (et non `readonly`) car le composant Form
 * la remplit champ par champ ; elle ne quitte jamais la couche présentation.
 *
 * `NotCompromisedPassword` est volontairement absent : il interroge une API externe (haveibeenpwned).
 * L'unicité de l'email n'est volontairement pas validée ici : elle révélerait quelles adresses ont un compte
 * (énumération) ; `RegistrationService::inscrire()` traite le cas sans le divulguer.
 */
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Veuillez saisir votre adresse email.')]
    #[Assert\Email(message: "Cette adresse email n'est pas valide.")]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Veuillez saisir un mot de passe.')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.')]
    #[Assert\PasswordStrength(message: 'Ce mot de passe est trop faible : mélangez majuscules, minuscules, chiffres et symboles.')]
    public ?string $plainPassword = null;

    /** Acceptation des conditions : facultative dans ce sandbox. */
    public bool $agreeTerms = false;
}
