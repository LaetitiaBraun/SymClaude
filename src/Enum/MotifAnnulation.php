<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Motif d'une annulation (transition `cancel`), obligatoire dans le contexte du workflow (ADR 0012 § 4).
 * Libellés : clés `commande.motif_annulation.*` du domaine `messages`.
 */
enum MotifAnnulation: string implements TranslatableInterface
{
    /** La cliente a annulé ou abandonné le paiement elle-même (aucun email). */
    case Cliente = 'cliente';
    /** Annulation par l'administration (back-office). */
    case Administration = 'administration';
    /** Stock insuffisant au moment du paiement. */
    case RuptureDeStock = 'rupture_de_stock';
    /** Commande en attente de paiement trop ancienne. */
    case Expiration = 'expiration';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('commande.motif_annulation.'.$this->value, [], null, $locale);
    }
}
