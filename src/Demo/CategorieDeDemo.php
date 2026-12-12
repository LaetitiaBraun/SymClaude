<?php

declare(strict_types=1);

namespace App\Demo;

use App\Enum\FormeDePiano;
use App\Enum\Langue;

/**
 * Une catégorie du catalogue de démo : données pures. Le français est la langue source ; le slug
 * est stable (il figure dans les liens de filtre, ADR 0011).
 */
final readonly class CategorieDeDemo
{
    public function __construct(
        public string $slug,
        public string $nom,
        public string $nomEn,
        public string $nomJa,
        public FormeDePiano $forme,
    ) {
    }

    /** Nom dans la langue demandée (le français est la langue source). */
    public function nom(Langue $langue): string
    {
        return match ($langue) {
            Langue::Francais => $this->nom,
            Langue::Anglais => $this->nomEn,
            Langue::Japonais => $this->nomJa,
        };
    }
}
