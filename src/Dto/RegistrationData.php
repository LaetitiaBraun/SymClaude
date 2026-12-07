<?php

declare(strict_types=1);

namespace App\Dto;

use App\Validator\MotDePasseRobuste;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'inscription. Classe mutable (et non `readonly`) car le composant Form
 * la remplit champ par champ ; elle ne quitte jamais la couche présentation.
 *
 * Mot de passe : contraintes communes de `MotDePasseRobuste` (dont `NotCompromisedPassword`, actif hors test).
 * L'unicité de l'email n'est volontairement pas validée ici : elle révélerait quelles adresses ont un compte
 * (énumération) ; `RegistrationService::inscrire()` traite le cas sans le divulguer.
 */
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Veuillez saisir votre adresse email.')]
    #[Assert\Email(message: "Cette adresse email n'est pas valide.")]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[MotDePasseRobuste]
    public ?string $plainPassword = null;

    /** Acceptation des conditions : facultative dans ce sandbox. */
    public bool $agreeTerms = false;
}
