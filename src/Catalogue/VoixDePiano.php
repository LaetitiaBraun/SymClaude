<?php

declare(strict_types=1);

namespace App\Catalogue;

use App\Entity\Product;

/**
 * Détermine la longueur (en cm) du piano utilisée par la synthèse sonore du navigateur.
 *
 * `Product` n'a pas de champ longueur (les caractéristiques sont dans la description) :
 * on lit la première occurrence de « NNN cm » dans la description, bornée à [140, 310] ;
 * à défaut, une valeur déterministe dans [150, 280] est dérivée de l'identifiant.
 */
final class VoixDePiano
{
    public const LONGUEUR_MIN = 140;
    public const LONGUEUR_MAX = 310;
    private const DEFAUT_MIN = 150;
    private const DEFAUT_MAX = 280;

    public function longueurEnCm(Product $product): int
    {
        return $this->longueurDepuis($product->getDescription(), $product->getId()->toRfc4122());
    }

    public function longueurDepuis(?string $description, string $identifiant): int
    {
        if (null !== $description && 1 === preg_match('/(?<!\d)(\d{3}) cm/u', $description, $m)) {
            return max(self::LONGUEUR_MIN, min(self::LONGUEUR_MAX, (int) $m[1]));
        }

        // Valeur stable : les 4 derniers octets hexadécimaux du SHA-256 de l'identifiant.
        $graine = hexdec(substr(hash('sha256', $identifiant), 0, 8));
        $plage = self::DEFAUT_MAX - self::DEFAUT_MIN + 1;

        return self::DEFAUT_MIN + (int) ($graine % $plage);
    }
}
