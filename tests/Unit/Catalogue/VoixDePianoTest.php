<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalogue;

use App\Catalogue\VoixDePiano;
use App\Entity\Category;
use App\Entity\Product;
use App\Enum\FormeDePiano;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(VoixDePiano::class)]
final class VoixDePianoTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function descriptionsProvider(): iterable
    {
        yield 'longueur dans la description' => ['Piano de 212 cm, finition noir poli.', 212];
        yield 'première occurrence retenue' => ['De 188 cm, et non 250 cm.', 188];
        yield 'trop court, borné à 140' => ['Piano de 100 cm.', 140];
        yield 'trop long, borné à 310' => ['Piano de 999 cm.', 310];
        yield 'borne basse' => ['Piano de 140 cm.', 140];
        yield 'borne haute' => ['Piano de 310 cm.', 310];
    }

    #[Test]
    #[DataProvider('descriptionsProvider')]
    public function laLongueurEstLueDansLaDescription(string $description, int $attendu): void
    {
        self::assertSame($attendu, (new VoixDePiano())->longueurDepuis($description, 'peu-importe'));
    }

    #[Test]
    public function sansLongueurLaValeurEstDeterministeEtBornee(): void
    {
        $voix = new VoixDePiano();

        foreach ([null, '', 'Un beau piano.', 'Mesure 12 cm de large.'] as $description) {
            for ($i = 0; $i < 60; ++$i) {
                $id = \sprintf('0190f3a0-0000-7000-8000-%012d', $i);
                $longueur = $voix->longueurDepuis($description, $id);

                self::assertGreaterThanOrEqual(150, $longueur);
                self::assertLessThanOrEqual(280, $longueur);
                self::assertSame($longueur, $voix->longueurDepuis($description, $id), 'Même identifiant, même longueur.');
            }
        }
    }

    #[Test]
    public function lesIdentifiantsDonnentDesLongueursVaries(): void
    {
        $voix = new VoixDePiano();
        $valeurs = [];
        for ($i = 0; $i < 40; ++$i) {
            $valeurs[$voix->longueurDepuis(null, \sprintf('id-%d', $i))] = true;
        }

        self::assertGreaterThan(10, \count($valeurs));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function descriptionsDroitesProvider(): iterable
    {
        yield 'cote dans la description' => ['Piano droit de 121 cm.', 121];
        yield 'trop haut, borné à 140' => ['Piano droit de 200 cm.', 140];
        yield 'borne basse' => ['Piano droit de 100 cm.', 100];
        yield 'borne haute' => ['Piano droit de 140 cm.', 140];
    }

    #[Test]
    #[DataProvider('descriptionsDroitesProvider')]
    public function laCoteDUnPianoDroitEstBorneEntre100Et140(string $description, int $attendu): void
    {
        $cote = (new VoixDePiano())->longueurDepuis($description, 'peu-importe', FormeDePiano::Droit);

        self::assertSame($attendu, $cote);
    }

    #[Test]
    public function uneCoteDeDeuxChiffresNEstPasLueEtDonneLeDefautDuDroit(): void
    {
        $cote = (new VoixDePiano())->longueurDepuis('Piano droit de 90 cm.', 'x', FormeDePiano::Droit);

        self::assertGreaterThanOrEqual(110, $cote, 'La regex exige trois chiffres : « 90 cm » n\'est pas lu.');
        self::assertLessThanOrEqual(132, $cote);
    }

    #[Test]
    public function uneCoteDeTroisChiffresInferieureA100EstBorneeA100(): void
    {
        self::assertSame(100, (new VoixDePiano())->longueurDepuis('Piano de 099 cm.', 'x', FormeDePiano::Droit));
    }

    #[Test]
    public function sansCoteLeDefautDUnPianoDroitEstDeterministeEtBorne(): void
    {
        $voix = new VoixDePiano();

        for ($i = 0; $i < 80; ++$i) {
            $id = \sprintf('0190f3a0-0000-7000-8000-%012d', $i);
            $longueur = $voix->longueurDepuis(null, $id, FormeDePiano::Droit);

            self::assertGreaterThanOrEqual(110, $longueur);
            self::assertLessThanOrEqual(132, $longueur);
            self::assertSame($longueur, $voix->longueurDepuis('Un beau piano.', $id, FormeDePiano::Droit), 'Même identifiant, même cote.');
        }
    }

    #[Test]
    public function lePianoAQueueResteInchangeAvecLaFormeExplicite(): void
    {
        $voix = new VoixDePiano();

        self::assertSame(140, $voix->longueurDepuis('Piano de 120 cm.', 'x', FormeDePiano::Queue), '120 cm borné à 140 pour un piano à queue.');
        self::assertSame(140, $voix->longueurDepuis('Piano de 120 cm.', 'x'), 'La forme par défaut est la queue.');
        self::assertSame(310, $voix->longueurDepuis('Piano de 999 cm.', 'x', FormeDePiano::Queue));

        for ($i = 0; $i < 60; ++$i) {
            $id = \sprintf('0190f3a0-0000-7000-8000-%012d', $i);
            $defaut = $voix->longueurDepuis(null, $id);

            self::assertGreaterThanOrEqual(150, $defaut);
            self::assertLessThanOrEqual(280, $defaut);
            self::assertSame($defaut, $voix->longueurDepuis(null, $id, FormeDePiano::Queue), 'Forme explicite ou implicite : même défaut.');
        }
    }

    #[Test]
    public function voixRenvoieLaFormeEtLaCoteDUneCategorieDroite(): void
    {
        $product = $this->produit(FormeDePiano::Droit, 'Piano droit de 121 cm.');

        self::assertSame(['forme' => 'droit', 'cote' => 121], (new VoixDePiano())->voix($product));
    }

    #[Test]
    public function voixRenvoieLaFormeEtLaCoteDUneCategorieAQueue(): void
    {
        $product = $this->produit(FormeDePiano::Queue, 'Piano de 212 cm.');

        self::assertSame(['forme' => 'queue', 'cote' => 212], (new VoixDePiano())->voix($product));
        self::assertSame(212, (new VoixDePiano())->longueurEnCm($product));
    }

    private function produit(FormeDePiano $forme, string $description): Product
    {
        $categorie = (new Category())->setForme($forme);

        return (new Product())->setCategory($categorie)->setDescription($description);
    }
}
