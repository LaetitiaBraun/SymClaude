<?php

declare(strict_types=1);

namespace App\Demo;

use App\Enum\Langue;

/**
 * Catalogue de démo : la catégorie unique et les douze pianos (marques fictives uniquement).
 * Partagé par `AppStory` (fixtures de dev et de test) et par les commandes `app:demo:*`, qui
 * fonctionnent aussi en production et ne dépendent donc ni de Foundry ni des fixtures.
 */
final class CatalogueDeDemo
{
    public const CATEGORIE = 'Pianos à queue';
    public const CATEGORIE_SLUG = 'pianos-a-queue';
    public const CATEGORIE_EN = 'Grand pianos';
    public const CATEGORIE_JA = 'グランドピアノ';

    /** Nom de la catégorie dans la langue demandée. */
    public static function categorie(Langue $langue): string
    {
        return match ($langue) {
            Langue::Francais => self::CATEGORIE,
            Langue::Anglais => self::CATEGORIE_EN,
            Langue::Japonais => self::CATEGORIE_JA,
        };
    }

    /**
     * [nom, type, longueur en cm, finition, prix en centimes, stock, actif, nom anglais, nom japonais] ; le rang est la position.
     */
    private const PIANOS = [
        ['Maison Valdorne Petit Crapaud', 'Crapaud', 148, 'noir laqué brillant', 1_650_000, 4, true, 'Maison Valdorne Petit Crapaud', 'メゾン・ヴァルドルヌ プティ・クラポー'],
        ['Atelier Kerlouan K155', 'Crapaud', 155, 'noyer satiné', 1_890_000, 3, true, 'Atelier Kerlouan K155', 'アトリエ・ケルーアン K155'],
        ['Montclair M175', 'Quart de queue', 175, 'noir laqué brillant', 2_790_000, 2, true, 'Montclair M175', 'モンクレール M175'],
        ['Harmonia Bellevue HB185', 'Quart de queue', 185, 'acajou verni', 3_250_000, 5, true, 'Harmonia Bellevue HB185', 'ハルモニア・ベルヴュー HB185'],
        ['Orfèvre & Fils Opale 188', 'Quart de queue', 188, 'blanc laqué', 3_890_000, 0, true, 'Orfèvre & Fils Opale 188', 'オルフェーヴル・エ・フィス オパール 188'],
        ['Maison Valdorne Cadence 200', 'Demi-queue', 200, 'noir laqué brillant', 5_490_000, 2, true, 'Maison Valdorne Cadence 200', 'メゾン・ヴァルドルヌ カデンス 200'],
        ['Atelier Kerlouan K212', 'Demi-queue', 212, 'palissandre poli', 6_950_000, 1, true, 'Atelier Kerlouan K212', 'アトリエ・ケルーアン K212'],
        ['Montclair M226', 'Trois-quarts de queue', 226, 'acajou de Cuba verni', 8_900_000, 1, true, 'Montclair M226', 'モンクレール M226'],
        ['Harmonia Bellevue HB235', 'Trois-quarts de queue', 235, 'noyer ancien satiné', 10_400_000, 3, true, 'Harmonia Bellevue HB235', 'ハルモニア・ベルヴュー HB235'],
        ['Orfèvre & Fils Prestige 275', 'Grand queue de concert', 275, 'noir laqué brillant', 14_800_000, 1, true, 'Orfèvre & Fils Prestige 275', 'オルフェーヴル・エ・フィス プレステージ 275'],
        ['Maison Valdorne Concerto 280', 'Grand queue de concert', 280, 'ébène poli', 18_000_000, 1, true, 'Maison Valdorne Concerto 280', 'メゾン・ヴァルドルヌ コンチェルト 280'],
        ['Montclair M170 Héritage (série épuisée)', 'Quart de queue', 170, 'acajou ciré', 2_450_000, 0, false, 'Montclair M170 Héritage (discontinued series)', 'モンクレール M170 エリタージュ（販売終了モデル）'],
    ];

    /**
     * @return list<PianoDeDemo>
     */
    public static function pianos(): array
    {
        $pianos = [];
        foreach (self::PIANOS as $rang => [$nom, $type, $longueur, $finition, $prix, $stock, $actif, $nomEn, $nomJa]) {
            $pianos[] = new PianoDeDemo($nom, $type, $longueur, $finition, $prix, $stock, $actif, $rang, $nomEn, $nomJa);
        }

        return $pianos;
    }
}
