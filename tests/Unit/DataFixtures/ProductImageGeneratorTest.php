<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataFixtures;

use App\DataFixtures\ProductImageGenerator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductImageGeneratorTest extends TestCase
{
    /** @var list<string> */
    private array $fichiers = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }
    }

    #[Test]
    public function l_image_est_un_jpeg_de_1200_par_900_de_taille_raisonnable(): void
    {
        $chemin = $this->generer(274, 'noir laqué brillant');

        $infos = getimagesize($chemin);
        self::assertNotFalse($infos);
        self::assertSame([1200, 900], [$infos[0], $infos[1]]);
        self::assertSame(\IMAGETYPE_JPEG, $infos[2]);
        self::assertLessThan(400 * 1024, filesize($chemin), 'Le fichier doit rester sous 400 Ko.');
    }

    #[Test]
    public function la_finition_change_la_couleur_de_la_caisse(): void
    {
        // Point de la paroi extérieure du côté des aigus (sous la ceinture), même longueur pour les deux.
        $noir = $this->luminanceMoyenne($this->generer(200, 'noir laqué'), 560, 560, 120, 40);
        $blanc = $this->luminanceMoyenne($this->generer(200, 'blanc laqué'), 560, 560, 120, 40);

        self::assertGreaterThan($noir + 60, $blanc, 'Un piano blanc doit être nettement plus clair qu\'un piano noir.');
    }

    #[Test]
    public function la_longueur_modifie_le_rendu_et_le_cadrage(): void
    {
        $court = $this->generer(148, 'noir laqué');
        $long = $this->generer(280, 'noir laqué');

        self::assertNotSame(md5_file($court), md5_file($long));
        // Le piano de concert est plus étendu : plus de pixels « clairs » sur la largeur de l'image que le crapaud.
        self::assertGreaterThan(
            $this->largeurOccupee($court) + 120,
            $this->largeurOccupee($long),
            'Un grand piano de concert doit occuper plus de largeur qu\'un crapaud.',
        );
    }

    #[Test]
    public function le_rendu_est_deterministe_et_les_pianos_restent_cadres(): void
    {
        foreach ([148, 200, 280] as $longueur) {
            $chemin = $this->generer($longueur, 'acajou verni');
            $largeur = $this->largeurOccupee($chemin);
            self::assertGreaterThan(500, $largeur, 'Le piano doit remplir l\'image.');
            self::assertLessThan(1190, $largeur, 'Le piano ne doit pas déborder du cadre.');
        }

        self::assertSame(
            $this->empreinte($this->generer(212, 'palissandre poli')),
            $this->empreinte($this->generer(212, 'palissandre poli')),
        );
    }

    private function generer(int $longueur, string $finition): string
    {
        $chemin = (new ProductImageGenerator())->generate($longueur, $finition)->getPathname();
        $this->fichiers[] = $chemin;

        return $chemin;
    }

    private function empreinte(string $chemin): string
    {
        $image = imagecreatefromjpeg($chemin);
        self::assertNotFalse($image);
        $pixels = '';
        for ($y = 0; $y < 900; $y += 50) {
            for ($x = 0; $x < 1200; $x += 50) {
                $pixels .= dechex(imagecolorat($image, $x, $y)).',';
            }
        }

        return md5($pixels);
    }

    private function luminanceMoyenne(string $chemin, int $x, int $y, int $largeur, int $hauteur): float
    {
        $image = imagecreatefromjpeg($chemin);
        self::assertNotFalse($image);
        $somme = 0.0;
        $nombre = 0;
        for ($j = $y; $j < $y + $hauteur; $j += 4) {
            for ($i = $x; $i < $x + $largeur; $i += 4) {
                $c = imagecolorat($image, $i, $j);
                $somme += (($c >> 16) & 255) * 0.3 + (($c >> 8) & 255) * 0.59 + ($c & 255) * 0.11;
                ++$nombre;
            }
        }

        return $somme / $nombre;
    }

    /**
     * Largeur (en pixels) entre les colonnes extrêmes dont la luminosité dépasse celle du fond sombre.
     */
    private function largeurOccupee(string $chemin): int
    {
        $image = imagecreatefromjpeg($chemin);
        self::assertNotFalse($image);
        $min = 1200;
        $max = 0;
        for ($x = 0; $x < 1200; $x += 4) {
            for ($y = 0; $y < 900; $y += 6) {
                $c = imagecolorat($image, $x, $y);
                if ((($c >> 16) & 255) > 90 || (($c >> 8) & 255) > 90) {
                    $min = min($min, $x);
                    $max = max($max, $x);
                    break;
                }
            }
        }

        return max(0, $max - $min);
    }
}
