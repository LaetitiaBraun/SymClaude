<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Formate un montant en centimes (int) au format français : « 16 500,00 € ».
 *
 * Calcul purement entier : aucun float n'intervient, même à l'affichage.
 */
final class PriceExtension
{
    #[AsTwigFilter('prix')]
    public function formatPrice(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        // Séparateur de milliers : espace fine insécable ; espace insécable avant « € ».
        $euros = number_format(intdiv($abs, 100), 0, '', "\u{202F}");

        return \sprintf("%s%s,%02d\u{00A0}€", $sign, $euros, $abs % 100);
    }
}
