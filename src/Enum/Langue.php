<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Langues du site (ADR 0010) : le français est la langue source et par défaut, sans préfixe d'URL ;
 * l'anglais et le japonais sont sous `/en` et `/ja`. Les valeurs sont les codes de `framework.enabled_locales`.
 */
enum Langue: string
{
    case Francais = 'fr';
    case Anglais = 'en';
    case Japonais = 'ja';

    /** Langue par défaut et langue source des textes. */
    public static function parDefaut(): self
    {
        return self::Francais;
    }

    /** Langue d'un code de locale ; le français pour un code inconnu ou absent. */
    public static function depuisCode(?string $code): self
    {
        return self::tryFrom((string) $code) ?? self::parDefaut();
    }

    /** Libellé du sélecteur : chaque langue s'écrit dans sa propre langue. */
    public function libelle(): string
    {
        return match ($this) {
            self::Francais => 'FR',
            self::Anglais => 'EN',
            self::Japonais => '日本語',
        };
    }

    /**
     * Locale ICU des dates et heures : l'anglais du site est britannique (« 19 December 2026 »), la locale
     * de routage `en` restant inchangée. Seul endroit de la correspondance.
     */
    public function localeDeFormatage(): string
    {
        return match ($this) {
            self::Anglais => 'en_GB',
            default => $this->value,
        };
    }

    /**
     * @return list<string> codes de toutes les langues, dans l'ordre de déclaration
     */
    public static function codes(): array
    {
        return array_map(static fn (self $l): string => $l->value, self::cases());
    }
}
