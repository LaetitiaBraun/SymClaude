<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\SujetContact;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire de contact. Classe mutable (remplie champ par champ par le composant Form) ;
 * elle n'est jamais enregistrée : elle ne sert qu'à composer l'email adressé à l'éditrice.
 */
final class ContactData
{
    /**
     * Pas de saut de ligne ni de caractère de contrôle ou de format : le nom figure dans un en-tête d'email.
     * Ne pas relever la limite de 100 caractères : elle neutralise deux CVE de symfony/mime.
     */
    #[Assert\NotBlank(message: 'contact.nom.obligatoire')]
    #[Assert\Length(max: 100, maxMessage: 'contact.trop_long')]
    #[Assert\Regex(pattern: '/^[^\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+\z/u', message: 'contact.nom.invalide')]
    public ?string $nom = null;

    #[Assert\NotBlank(message: 'email.obligatoire')]
    // Un seul message par champ : le mode strict (RFC) n'est évalué que si le mode HTML5 a passé. HTML5 laisse
    // passer « a..b@ », « .a@ » et « a.@ », que `Symfony\Component\Mime\Address` refuserait ensuite (erreur 500).
    #[Assert\Sequentially([
        new Assert\Email(message: 'email.invalide', mode: Assert\Email::VALIDATION_MODE_HTML5),
        new Assert\Email(message: 'email.invalide', mode: Assert\Email::VALIDATION_MODE_STRICT),
    ])]
    #[Assert\Length(max: 180, maxMessage: 'contact.trop_long')]
    public ?string $email = null;

    #[Assert\NotNull(message: 'contact.sujet.obligatoire')]
    public ?SujetContact $sujet = null;

    #[Assert\NotBlank(message: 'contact.message.obligatoire')]
    #[Assert\Length(min: 10, max: 3000, minMessage: 'contact.message.trop_court', maxMessage: 'contact.trop_long')]
    public ?string $message = null;
}
