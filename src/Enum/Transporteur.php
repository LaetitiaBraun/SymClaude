<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Transporteurs fictifs de la démo (ADR 0012 § 2). Le libellé (clés `commande.transporteur.*`, domaine `messages`)
 * se traduit par `|trans` en Twig ou `$translator->trans($transporteur)` en PHP.
 */
enum Transporteur: string implements TranslatableInterface
{
    case Pianissimo = 'pianissimo';

    /** Transporteur utilisé pour toute nouvelle expédition. */
    public static function parDefaut(): self
    {
        return self::Pianissimo;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('commande.transporteur.'.$this->value, [], null, $locale);
    }
}
