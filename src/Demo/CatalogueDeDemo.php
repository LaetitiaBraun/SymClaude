<?php

declare(strict_types=1);

namespace App\Demo;

use App\Enum\FormeDePiano;
use App\Enum\Langue;

/**
 * Catalogue de démo : les deux catégories et les vingt-quatre pianos (marques fictives uniquement).
 * Partagé par `AppStory` (fixtures de dev et de test) et par les commandes `app:demo:*`, qui
 * fonctionnent aussi en production et ne dépendent donc ni de Foundry ni des fixtures.
 */
final class CatalogueDeDemo
{
    public const CATEGORIE = 'Pianos à queue';
    public const CATEGORIE_SLUG = 'pianos-a-queue';
    public const CATEGORIE_EN = 'Grand pianos';
    public const CATEGORIE_JA = 'グランドピアノ';
    public const CATEGORIE_DROITS_SLUG = 'pianos-droits';

    /** Slug de la catégorie de démo qui accueille les pianos d'une forme. */
    public static function slugDeLaForme(FormeDePiano $forme): string
    {
        return match ($forme) {
            FormeDePiano::Queue => self::CATEGORIE_SLUG,
            FormeDePiano::Droit => self::CATEGORIE_DROITS_SLUG,
        };
    }

    /**
     * @return list<CategorieDeDemo>
     */
    public static function categories(): array
    {
        return [
            new CategorieDeDemo(self::CATEGORIE_SLUG, self::CATEGORIE, self::CATEGORIE_EN, self::CATEGORIE_JA, FormeDePiano::Queue),
            new CategorieDeDemo(self::CATEGORIE_DROITS_SLUG, 'Pianos droits', 'Upright pianos', 'アップライトピアノ', FormeDePiano::Droit),
        ];
    }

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
     * [nom, type, cote en cm, finition, prix en centimes, stock, actif, nom anglais, nom japonais] ; le rang est la position.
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
     * Pianos droits (rangs 12 à 23, après les pianos à queue) ; même format ; la cote est la hauteur en cm.
     */
    private const PIANOS_DROITS = [
        ['Montclair C108', 'Console', 108, 'noyer satiné', 429_000, 5, true, 'Montclair C108', 'モンクレール C108'],
        ['Harmonia Bellevue Menuet 110', 'Console', 110, 'blanc laqué', 489_000, 4, true, 'Harmonia Bellevue Menuet 110', 'ハルモニア・ベルヴュー メヌエット 110'],
        ['Atelier Kerlouan K114', "Piano droit d'étude", 114, 'noir laqué brillant', 559_000, 6, true, 'Atelier Kerlouan K114', 'アトリエ・ケルーアン K114'],
        ['Maison Valdorne Solfège 116', "Piano droit d'étude", 116, 'acajou verni', 629_000, 3, true, 'Maison Valdorne Solfège 116', 'メゾン・ヴァルドルヌ ソルフェージュ 116'],
        ['Montclair M118', "Piano droit d'étude", 118, 'noir laqué brillant', 690_000, 0, true, 'Montclair M118', 'モンクレール M118'],
        ['Orfèvre & Fils Atelier 121', "Piano droit d'étude", 121, 'noyer satiné', 849_000, 2, true, 'Orfèvre & Fils Atelier 121', 'オルフェーヴル・エ・フィス アトリエ 121'],
        ['Harmonia Bellevue HB123', 'Piano droit professionnel', 123, 'noir laqué brillant', 990_000, 3, true, 'Harmonia Bellevue HB123', 'ハルモニア・ベルヴュー HB123'],
        ['Atelier Kerlouan K125', 'Piano droit professionnel', 125, 'palissandre poli', 1_190_000, 2, true, 'Atelier Kerlouan K125', 'アトリエ・ケルーアン K125'],
        ['Maison Valdorne Nocturne 126', 'Piano droit professionnel', 126, 'noyer ancien satiné', 1_390_000, 1, true, 'Maison Valdorne Nocturne 126', 'メゾン・ヴァルドルヌ ノクターン 126'],
        ['Montclair M131', 'Piano droit de concert', 131, 'noir laqué brillant', 1_690_000, 2, true, 'Montclair M131', 'モンクレール M131'],
        ['Orfèvre & Fils Prestige 132', 'Piano droit de concert', 132, 'ébène poli', 2_290_000, 1, true, 'Orfèvre & Fils Prestige 132', 'オルフェーヴル・エ・フィス プレステージ 132'],
        ['Atelier Kerlouan K112 Patrimoine (série épuisée)', "Piano droit d'étude", 112, 'acajou ciré', 390_000, 0, false, 'Atelier Kerlouan K112 Patrimoine (discontinued series)', 'アトリエ・ケルーアン K112 パトリモワーヌ（販売終了モデル）'],
    ];

    /**
     * @return list<PianoDeDemo>
     */
    public static function pianos(): array
    {
        $pianos = [];
        $rang = 0;
        foreach ([[FormeDePiano::Queue, self::PIANOS], [FormeDePiano::Droit, self::PIANOS_DROITS]] as [$forme, $lignes]) {
            foreach ($lignes as [$nom, $type, $cote, $finition, $prix, $stock, $actif, $nomEn, $nomJa]) {
                $pianos[] = new PianoDeDemo($nom, $type, $cote, $finition, $prix, $stock, $actif, $rang, $nomEn, $nomJa, $forme);
                ++$rang;
            }
        }

        return $pianos;
    }
}
