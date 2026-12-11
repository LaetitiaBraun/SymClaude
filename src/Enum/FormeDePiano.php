<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Forme des pianos d'une catégorie (ADR 0011 § 3) : pilote le dessin et le son.
 */
enum FormeDePiano: string
{
    case Queue = 'queue';
    case Droit = 'droit';

    /** Libellé français (back-office, en français seulement). */
    public function libelle(): string
    {
        return match ($this) {
            self::Queue => 'Piano à queue',
            self::Droit => 'Piano droit',
        };
    }
}
