<?php

declare(strict_types=1);

namespace App\Tests\Unit\Demo;

use App\Demo\CatalogueDeDemo;
use App\Demo\CategorieDeDemo;
use App\Demo\PianoDeDemo;
use App\Enum\FormeDePiano;
use App\Enum\Langue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CatalogueDeDemo::class)]
final class CatalogueDeDemoTest extends TestCase
{
    /**
     * UUID des 12 pianos à queue, relevés sur l'état committé avant l'ajout des pianos droits :
     * ils figurent dans des URL `/piano/{uuid}` qui doivent survivre aux rechargements de la démo.
     */
    private const UUID_PIANOS_A_QUEUE = [
        0 => ['Maison Valdorne Petit Crapaud', '019b76da-a800-72c3-a508-52f53bfe388e'],
        1 => ['Atelier Kerlouan K155', '019b76da-abe8-7c4f-9c47-f8c0268d2d98'],
        2 => ['Montclair M175', '019b76da-afd0-7710-a165-5b47de44c511'],
        3 => ['Harmonia Bellevue HB185', '019b76da-b3b8-714a-8881-d4b8674f298a'],
        4 => ['Orfèvre & Fils Opale 188', '019b76da-b7a0-7f3a-ab0e-5b9cfed81601'],
        5 => ['Maison Valdorne Cadence 200', '019b76da-bb88-766c-b0d5-b68cbc4127d8'],
        6 => ['Atelier Kerlouan K212', '019b76da-bf70-7111-aad4-21815e17b589'],
        7 => ['Montclair M226', '019b76da-c358-77d5-ab5a-85ba29c028b3'],
        8 => ['Harmonia Bellevue HB235', '019b76da-c740-7c0b-ae25-924cd2c7c8b0'],
        9 => ['Orfèvre & Fils Prestige 275', '019b76da-cb28-712f-a3d6-ad09b86d130d'],
        10 => ['Maison Valdorne Concerto 280', '019b76da-cf10-7b69-a526-620d57c0de67'],
        11 => ['Montclair M170 Héritage (série épuisée)', '019b76da-d2f8-7173-aeda-0d22b17126c9'],
    ];

    #[Test]
    public function lesUuidDesPianosAQueueSontFigesEtIdentiquesAuxAnciens(): void
    {
        $pianos = CatalogueDeDemo::pianos();

        foreach (self::UUID_PIANOS_A_QUEUE as $rang => [$nom, $uuid]) {
            self::assertSame($nom, $pianos[$rang]->nom, \sprintf('Le piano de rang %d ne doit pas changer de nom.', $rang));
            self::assertSame($rang, $pianos[$rang]->rang);
            self::assertSame($uuid, $pianos[$rang]->id()->toRfc4122(), \sprintf('L\'UUID de « %s » ne doit jamais changer.', $nom));
        }
    }

    #[Test]
    public function lesNomsSontUniques(): void
    {
        $noms = array_map(static fn (PianoDeDemo $p): string => $p->nom, CatalogueDeDemo::pianos());

        self::assertCount(24, $noms, 'Le catalogue compte 24 pianos.');
        self::assertSame($noms, array_values(array_unique($noms)), 'Deux pianos portent le même nom.');
    }

    #[Test]
    public function lesRangsSontUniquesEtConsecutifsDeZeroAVingtTrois(): void
    {
        $rangs = array_map(static fn (PianoDeDemo $p): int => $p->rang, CatalogueDeDemo::pianos());

        self::assertSame(range(0, 23), $rangs, 'Les rangs doivent aller de 0 à 23, sans trou ni doublon.');
    }

    #[Test]
    public function lesRangsZeroAOnzeSontAQueueEtDouzeAVingtTroisDroits(): void
    {
        foreach (CatalogueDeDemo::pianos() as $piano) {
            self::assertSame(
                $piano->rang < 12 ? FormeDePiano::Queue : FormeDePiano::Droit,
                $piano->forme,
                \sprintf('Forme inattendue pour « %s » (rang %d).', $piano->nom, $piano->rang),
            );
        }
    }

    #[Test]
    public function chaqueCategorieDeFormeEstConnueEtLesSlugsSontUniques(): void
    {
        $categories = CatalogueDeDemo::categories();
        $slugs = array_map(static fn (CategorieDeDemo $c): string => $c->slug, $categories);

        self::assertCount(2, $categories);
        self::assertSame($slugs, array_values(array_unique($slugs)), 'Les slugs de catégories doivent être uniques.');
        self::assertSame(FormeDePiano::Queue, $categories[0]->forme);
        self::assertSame(CatalogueDeDemo::CATEGORIE_SLUG, $categories[0]->slug);
        self::assertSame(FormeDePiano::Droit, $categories[1]->forme);
        self::assertSame(CatalogueDeDemo::CATEGORIE_DROITS_SLUG, $categories[1]->slug);

        foreach (CatalogueDeDemo::pianos() as $piano) {
            self::assertContains(CatalogueDeDemo::slugDeLaForme($piano->forme), $slugs, \sprintf('« %s » n\'a pas de catégorie connue.', $piano->nom));
        }
    }

    #[Test]
    public function chaqueCategorieEstTraduiteDansLesTroisLangues(): void
    {
        foreach (CatalogueDeDemo::categories() as $categorie) {
            foreach (Langue::cases() as $langue) {
                self::assertNotSame('', trim($categorie->nom($langue)), \sprintf('Nom de « %s » manquant en %s.', $categorie->slug, $langue->value));
            }
        }
    }

    #[Test]
    public function chaqueTypeEtChaqueFinitionSontTraduitsDansLesTroisLangues(): void
    {
        foreach (CatalogueDeDemo::pianos() as $piano) {
            foreach (Langue::cases() as $langue) {
                // Une exception LogicException signale un type ou une finition sans traduction.
                $description = $piano->description($langue);
                self::assertStringContainsString((string) $piano->coteCm, $description, \sprintf('Cote absente (%s, « %s »).', $langue->value, $piano->nom));
                self::assertNotSame('', trim($piano->nom($langue)));
            }
        }
    }

    #[Test]
    public function lesPrixSontDesEntiersEnCentimesEtLeDernierPianoDeChaqueFormeEstInactif(): void
    {
        $pianos = CatalogueDeDemo::pianos();

        foreach ($pianos as $piano) {
            self::assertGreaterThan(0, $piano->prixEnCentimes);
            self::assertSame(11 === $piano->rang % 12, !$piano->actif, \sprintf('Seul le dernier piano de chaque forme est inactif (« %s »).', $piano->nom));
        }
    }
}
