<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * Formate un montant en centimes (int) selon la langue courante (ADR 0010 § 4), toujours en euros :
 * « 16 500,00 € » en français, « €16,500.00 » en anglais et en japonais.
 *
 * Calcul purement entier : aucun float n'intervient, même à l'affichage (ni NumberFormatter ni format_currency).
 */
final class PriceExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[AsTwigFilter('prix')]
    public function formatPrice(int $cents): string
    {
        $negatif = $cents < 0;
        $abs = abs($cents);
        $entier = intdiv($abs, 100);
        $decimales = \sprintf('%02d', $abs % 100);

        if ('fr' === $this->translator->getLocale()) {
            // Séparateur de milliers : espace fine insécable ; espace insécable avant « € ».
            $euros = number_format($entier, 0, '', "\u{202F}");

            return \sprintf("%s%s,%s\u{00A0}€", $negatif ? '-' : '', $euros, $decimales);
        }

        // Anglais et japonais : symbole devant, virgule des milliers, point décimal.
        return \sprintf('%s€%s.%s', $negatif ? '-' : '', number_format($entier, 0, '', ','), $decimales);
    }
}
