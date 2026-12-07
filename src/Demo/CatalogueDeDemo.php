<?php

declare(strict_types=1);

namespace App\Demo;

/**
 * Catalogue de démo : la catégorie unique et les douze pianos (marques fictives uniquement).
 * Partagé par `AppStory` (fixtures de dev et de test) et par les commandes `app:demo:*`, qui
 * fonctionnent aussi en production et ne dépendent donc ni de Foundry ni des fixtures.
 */
final class CatalogueDeDemo
{
    public const CATEGORIE = 'Pianos à queue';

    /**
     * [nom, type, longueur en cm, finition, prix en centimes, stock, actif] ; le rang est la position.
     */
    private const PIANOS = [
        ['Maison Valdorne Petit Crapaud', 'Crapaud', 148, 'noir laqué brillant', 1_650_000, 4, true],
        ['Atelier Kerlouan K155', 'Crapaud', 155, 'noyer satiné', 1_890_000, 3, true],
        ['Montclair M175', 'Quart de queue', 175, 'noir laqué brillant', 2_790_000, 2, true],
        ['Harmonia Bellevue HB185', 'Quart de queue', 185, 'acajou verni', 3_250_000, 5, true],
        ['Orfèvre & Fils Opale 188', 'Quart de queue', 188, 'blanc laqué', 3_890_000, 0, true],
        ['Maison Valdorne Cadence 200', 'Demi-queue', 200, 'noir laqué brillant', 5_490_000, 2, true],
        ['Atelier Kerlouan K212', 'Demi-queue', 212, 'palissandre poli', 6_950_000, 1, true],
        ['Montclair M226', 'Trois-quarts de queue', 226, 'acajou de Cuba verni', 8_900_000, 1, true],
        ['Harmonia Bellevue HB235', 'Trois-quarts de queue', 235, 'noyer ancien satiné', 10_400_000, 3, true],
        ['Orfèvre & Fils Prestige 275', 'Grand queue de concert', 275, 'noir laqué brillant', 14_800_000, 1, true],
        ['Maison Valdorne Concerto 280', 'Grand queue de concert', 280, 'ébène poli', 18_000_000, 1, true],
        ['Montclair M170 Héritage (série épuisée)', 'Quart de queue', 170, 'acajou ciré', 2_450_000, 0, false],
    ];

    /**
     * @return list<PianoDeDemo>
     */
    public static function pianos(): array
    {
        $pianos = [];
        foreach (self::PIANOS as $rang => [$nom, $type, $longueur, $finition, $prix, $stock, $actif]) {
            $pianos[] = new PianoDeDemo($nom, $type, $longueur, $finition, $prix, $stock, $actif, $rang);
        }

        return $pianos;
    }
}
