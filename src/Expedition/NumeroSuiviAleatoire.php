<?php

declare(strict_types=1);

namespace App\Expedition;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Numéro de suivi `PN-XXXX-XXXX-XXXX` : 12 caractères en base 32 de Crockford (sans I, L, O, U),
 * soit 60 bits issus de `random_bytes()`. L'index unique de la base refuserait une collision.
 */
#[AsAlias(GenerateurNumeroSuivi::class)]
final class NumeroSuiviAleatoire implements GenerateurNumeroSuivi
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function generer(): string
    {
        /** @var array{1: int} $lu */
        $lu = unpack('J', random_bytes(8));

        return self::depuisEntier($lu[1]);
    }

    /**
     * Formate les 60 bits de poids faible d'un entier (déterminisme des fabriques de démo).
     */
    public static function depuisEntier(int $valeur): string
    {
        $caracteres = '';
        for ($i = 0; $i < 12; ++$i) {
            $caracteres .= self::ALPHABET[($valeur >> (5 * $i)) & 31];
        }

        return 'PN-'.implode('-', str_split($caracteres, 4));
    }
}
