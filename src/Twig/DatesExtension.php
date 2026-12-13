<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\Langue;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;

/**
 * Dates du site selon la langue courante (celle du traducteur : requête HTTP ou `LocaleSwitcher` pour les emails),
 * au fuseau Europe/Brussels. L'anglais suit le format britannique (« 19 December 2026 ») grâce à
 * `Langue::localeDeFormatage()`.
 */
final class DatesExtension
{
    private const FUSEAU = 'Europe/Brussels';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /** Date seule : style ICU `short`, `medium`, `long` ou `full`. */
    #[AsTwigFilter('date_site', needsEnvironment: true)]
    public function dateSite(Environment $env, \DateTimeInterface|string $date, string $style = 'medium'): string
    {
        return $env->getExtension(IntlExtension::class)
            ->formatDate($env, $date, $style, timezone: self::FUSEAU, locale: $this->locale());
    }

    /** Date et heure. */
    #[AsTwigFilter('date_heure_site', needsEnvironment: true)]
    public function dateHeureSite(Environment $env, \DateTimeInterface|string $date, string $styleDate = 'medium', string $styleHeure = 'short'): string
    {
        return $env->getExtension(IntlExtension::class)
            ->formatDateTime($env, $date, $styleDate, $styleHeure, timezone: self::FUSEAU, locale: $this->locale());
    }

    private function locale(): string
    {
        return Langue::depuisCode($this->translator->getLocale())->localeDeFormatage();
    }
}
