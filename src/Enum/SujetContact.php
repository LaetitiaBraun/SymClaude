<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sujet du formulaire de contact : liste fermée, jamais un texte libre.
 * Libellés : clés `contact.sujet.*` du domaine `messages`.
 */
enum SujetContact: string implements TranslatableInterface
{
    case Piano = 'piano';
    case Commande = 'commande';
    case DonneesPersonnelles = 'donnees_personnelles';
    case Autre = 'autre';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('contact.sujet.'.$this->value, [], null, $locale);
    }
}
