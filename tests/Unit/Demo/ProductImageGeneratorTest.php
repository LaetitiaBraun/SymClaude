<?php

declare(strict_types=1);

namespace App\Tests\Unit\Demo;

use App\Demo\ProductImageGenerator;
use App\Enum\FormeDePiano;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * Non-régression des pianos à queue après l'extraction du code commun (lot 2 de l'ADR 0011).
     *
     * Les valeurs ci-dessous sont la luminance moyenne de 108 cellules de 100 × 100 px (grille de
     * 12 × 9), relevée sur les images produites AVANT l'extraction. Les empreintes SHA-256 exactes des
     * JPEG ne sont pas comparées : la CI installe PHP avec `setup-php` et non avec l'image Docker, donc
     * la version de GD ou de libjpeg peut différer et changer les octets sans régression du dessin.
     * Une tolérance de 4 niveaux (sur 255) absorbe l'encodeur mais détecte tout changement de forme,
     * de couleur ou de cadrage. Si le dessin des pianos à queue change volontairement, relever à
     * nouveau ces valeurs.
     *
     * @return iterable<string, array{int, string, list<int>}>
     */
    public static function pianosAQueueDeReference(): iterable
    {
        yield '148 cm noir laqué brillant' => [148, 'noir laqué brillant', [
            7, 10, 14, 18, 22, 25, 28, 36, 29, 14, 10, 8,
            12, 16, 23, 31, 38, 59, 66, 60, 32, 23, 16, 12,
            16, 23, 32, 43, 52, 48, 58, 56, 45, 32, 23, 16,
            20, 28, 43, 63, 56, 102, 130, 130, 107, 41, 28, 20,
            22, 30, 47, 98, 86, 75, 114, 157, 61, 40, 30, 22,
            22, 29, 38, 73, 123, 93, 74, 55, 34, 37, 29, 22,
            22, 30, 40, 34, 53, 79, 37, 26, 26, 37, 30, 22,
            17, 23, 31, 44, 80, 39, 23, 21, 38, 31, 23, 17,
            8, 11, 13, 16, 18, 19, 7, 14, 16, 13, 11, 8,
        ]];
        yield '275 cm acajou de Cuba verni' => [275, 'acajou de Cuba verni', [
            7, 10, 14, 18, 22, 25, 25, 22, 41, 30, 10, 8,
            12, 16, 23, 31, 46, 75, 89, 93, 72, 25, 16, 12,
            16, 23, 32, 46, 92, 83, 77, 91, 90, 59, 23, 16,
            20, 28, 40, 71, 90, 112, 136, 148, 157, 122, 28, 20,
            22, 43, 102, 107, 110, 152, 168, 148, 64, 31, 29, 22,
            22, 30, 118, 115, 118, 127, 113, 43, 20, 19, 26, 22,
            22, 28, 32, 104, 106, 53, 32, 28, 40, 41, 30, 22,
            17, 23, 35, 69, 54, 22, 23, 35, 40, 31, 23, 17,
            8, 11, 13, 12, 15, 10, 17, 18, 16, 13, 11, 8,
        ]];
    }

    /**
     * @param list<int> $attendu
     */
    #[Test]
    #[DataProvider('pianosAQueueDeReference')]
    public function les_pianos_a_queue_n_ont_pas_change_apres_l_extraction_du_code_commun(int $longueur, string $finition, array $attendu): void
    {
        $image = imagecreatefromjpeg($this->generer($longueur, $finition));
        self::assertNotFalse($image);

        $ecarts = [];
        foreach ($attendu as $rang => $luminance) {
            $mesure = $this->luminanceCellule($image, ($rang % 12) * 100, intdiv($rang, 12) * 100);
            if (abs($mesure - $luminance) > 4) {
                $ecarts[] = \sprintf('cellule %d : %d au lieu de %d', $rang, $mesure, $luminance);
            }
        }

        self::assertSame([], $ecarts, 'Le dessin du piano à queue a changé.');
    }

    #[Test]
    public function le_piano_droit_est_un_jpeg_de_1200_par_900(): void
    {
        $chemin = $this->generer(121, 'noyer satiné', FormeDePiano::Droit);

        $infos = getimagesize($chemin);
        self::assertNotFalse($infos);
        self::assertSame([1200, 900], [$infos[0], $infos[1]]);
        self::assertSame(\IMAGETYPE_JPEG, $infos[2]);
        self::assertLessThan(400 * 1024, filesize($chemin), 'Le fichier doit rester sous 400 Ko.');
    }

    #[Test]
    public function le_piano_droit_est_deterministe_et_differe_du_piano_a_queue(): void
    {
        $droit = $this->empreinte($this->generer(116, 'acajou verni', FormeDePiano::Droit));

        self::assertSame($droit, $this->empreinte($this->generer(116, 'acajou verni', FormeDePiano::Droit)));
        self::assertNotSame($droit, $this->empreinte($this->generer(116, 'acajou verni')));
    }

    #[Test]
    public function le_piano_droit_est_cadre_pour_une_console_un_piano_d_etude_et_un_piano_de_studio(): void
    {
        foreach ([105, 121, 135] as $hauteur) {
            $image = imagecreatefromjpeg($this->generer($hauteur, 'blanc laqué', FormeDePiano::Droit));
            self::assertNotFalse($image);

            // Les quatre coins gardent la couleur sombre du fond ; le piano blanc est au centre.
            foreach ([[0, 0], [1100, 0], [0, 800], [1100, 800]] as [$x, $y]) {
                self::assertLessThan(45, $this->luminanceCellule($image, $x, $y), \sprintf('Coin (%d, %d) trop clair pour %d cm.', $x, $y, $hauteur));
            }
            self::assertGreaterThan(110, $this->luminanceCellule($image, 550, 400), \sprintf('Le piano de %d cm doit occuper le centre.', $hauteur));
        }
    }

    #[Test]
    public function la_finition_change_la_couleur_du_piano_droit(): void
    {
        // Flanc côté des aigus, même hauteur pour les deux.
        $noir = $this->luminanceMoyenne($this->generer(121, 'noir laqué', FormeDePiano::Droit), 850, 400, 60, 200);
        $blanc = $this->luminanceMoyenne($this->generer(121, 'blanc laqué', FormeDePiano::Droit), 850, 400, 60, 200);

        self::assertGreaterThan($noir + 60, $blanc, 'Un piano droit blanc doit être nettement plus clair qu\'un noir.');
    }

    private function luminanceCellule(\GdImage $image, int $x, int $y): int
    {
        $somme = 0.0;
        $nombre = 0;
        for ($j = $y; $j < $y + 100; $j += 2) {
            for ($i = $x; $i < $x + 100; $i += 2) {
                $c = imagecolorat($image, $i, $j);
                $somme += (($c >> 16) & 255) * 0.3 + (($c >> 8) & 255) * 0.59 + ($c & 255) * 0.11;
                ++$nombre;
            }
        }

        return (int) round($somme / $nombre);
    }

    private function generer(int $longueur, string $finition, FormeDePiano $forme = FormeDePiano::Queue): string
    {
        $chemin = (new ProductImageGenerator())->generate($longueur, $finition, $forme)->getPathname();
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
