<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Règles communes à tout mot de passe en clair choisi dans l'application : inscription, réinitialisation et
 * création d'un administrateur en console. `NotCompromisedPassword` interroge l'API haveibeenpwned ;
 * `skipOnError` ignore une panne du service plutôt que de bloquer l'utilisatrice. Il est désactivé en test
 * (`framework.validation.not_compromised_password`) : aucun appel réseau.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::TARGET_PARAMETER | \Attribute::IS_REPEATABLE)]
final class MotDePasseRobuste extends Compound
{
    public const LONGUEUR_MINIMALE = 12;

    /**
     * @param array<string, mixed> $options
     *
     * @return list<\Symfony\Component\Validator\Constraint>
     */
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\NotBlank(message: 'Veuillez saisir un mot de passe.'),
            new Assert\Length(min: self::LONGUEUR_MINIMALE, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.'),
            new Assert\PasswordStrength(message: 'Ce mot de passe est trop faible : mélangez majuscules, minuscules, chiffres et symboles.'),
            new Assert\NotCompromisedPassword(message: 'Ce mot de passe figure dans une fuite de données connue : choisissez-en un autre.', skipOnError: true),
        ];
    }
}
