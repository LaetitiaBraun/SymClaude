<?php

declare(strict_types=1);

namespace App\Catalogue;

use App\Entity\Product;
use App\Enum\FormeDePiano;

/**
 * Détermine la longueur (en cm) du piano utilisée par la synthèse sonore du navigateur.
 *
 * `Product` n'a pas de champ longueur (les caractéristiques sont dans la description) :
 * on lit la première occurrence de « NNN cm » dans la description, bornée selon la forme de la
 * catégorie (ADR 0011 § 3) : queue [140, 310], droit [100, 140] ; à défaut, une valeur
 * déterministe dérivée de l'identifiant : queue [150, 280], droit [110, 132].
 */
final class VoixDePiano
{
    public const LONGUEUR_MIN = 140;
    public const LONGUEUR_MAX = 310;
    private const DEFAUT_MIN = 150;
    private const DEFAUT_MAX = 280;

    public const DROIT_LONGUEUR_MIN = 100;
    public const DROIT_LONGUEUR_MAX = 140;
    private const DROIT_DEFAUT_MIN = 110;
    private const DROIT_DEFAUT_MAX = 132;

    /**
     * @return array{forme: string, cote: int} forme (valeur de l'enum) et cote en cm
     */
    public function voix(Product $product): array
    {
        $forme = $product->getCategory()->getForme();

        return [
            'forme' => $forme->value,
            'cote' => $this->longueurDepuis($product->getDescription(), $product->getId()->toRfc4122(), $forme),
        ];
    }

    public function longueurEnCm(Product $product): int
    {
        return $this->voix($product)['cote'];
    }

    public function longueurDepuis(?string $description, string $identifiant, FormeDePiano $forme = FormeDePiano::Queue): int
    {
        [$min, $max, $defautMin, $defautMax] = FormeDePiano::Droit === $forme
            ? [self::DROIT_LONGUEUR_MIN, self::DROIT_LONGUEUR_MAX, self::DROIT_DEFAUT_MIN, self::DROIT_DEFAUT_MAX]
            : [self::LONGUEUR_MIN, self::LONGUEUR_MAX, self::DEFAUT_MIN, self::DEFAUT_MAX];

        if (null !== $description && 1 === preg_match('/(?<!\d)(\d{3}) cm/u', $description, $m)) {
            return max($min, min($max, (int) $m[1]));
        }

        // Valeur stable : les 4 premiers octets du SHA-256 de l'identifiant.
        $graine = hexdec(substr(hash('sha256', $identifiant), 0, 8));

        return $defautMin + (int) ($graine % ($defautMax - $defautMin + 1));
    }
}
