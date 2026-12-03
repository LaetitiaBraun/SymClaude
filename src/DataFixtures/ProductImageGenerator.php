<?php

declare(strict_types=1);

namespace App\DataFixtures;

use Vich\UploaderBundle\FileAbstraction\ReplacingFile;

/**
 * Aide DEV / TEST uniquement : dessine avec GD une silhouette de piano à queue vue de dessus
 * (couvercle ouvert : cadre en fonte, cordes, clavier) et l'enregistre en JPEG.
 *
 * Les données pilotent le dessin : la longueur de la caisse est proportionnelle à la longueur
 * réelle (la largeur reste constante) et la couleur de la caisse suit la finition.
 * Le rendu est déterministe : il ne dépend que de la longueur et de la finition.
 *
 * Choix de la vue de dessus : c'est la plus reconnaissable (aile, courbe de l'échine, clavier) et
 * la seule où la longueur se compare d'un coup d'œil entre un crapaud et un grand queue de concert.
 *
 * Le dessin est fait sur un canevas trois fois plus grand puis réduit avec `imagecopyresampled`
 * (anticrénelage). Aucun texte, aucun téléchargement.
 *
 * Le fichier est créé dans le répertoire temporaire du système ; c'est Vich
 * (via `Product::setImageFile()`) qui le copie ensuite dans `public/uploads/products/`
 * sous un nom unique. Vich n'accepte qu'un `UploadedFile` ou un `ReplacingFile` : un `File`
 * simple est ignoré sans erreur. `ReplacingFile` (avec suppression du temporaire après copie)
 * est le moyen prévu hors requête HTTP.
 */
final class ProductImageGenerator
{
    private const WIDTH = 1200;
    private const HEIGHT = 900;
    /** Facteur de suréchantillonnage pour l'anticrénelage. */
    private const SCALE = 3;

    /** Largeur de la caisse en cm : constante, comme sur un vrai piano. */
    private const CASE_WIDTH_CM = 152.0;
    /** Profondeur du bloc clavier (touches, feutre, planche) devant la caisse, en cm. */
    private const KEYBED_CM = 24.0;
    /** Pixels (du canevas agrandi) par centimètre : un 280 cm tient dans le cadre avec des marges. */
    /** Bord avant du clavier ancré à cette fraction de la hauteur : les claviers sont alignés d'une image à l'autre. */
    private const BASELINE = 0.85;
    private const PX_PER_CM = 7.1;

    /**
     * Couleurs de caisse [base, reflet] selon un mot-clé de la finition (premier trouvé).
     *
     * @var array<string, array{0: array{int, int, int}, 1: array{int, int, int}}>
     */
    private const FINISHES = [
        'noir' => [[20, 17, 16], [92, 86, 84]],
        'ébène' => [[20, 17, 16], [92, 86, 84]],
        'ebene' => [[20, 17, 16], [92, 86, 84]],
        'noyer' => [[94, 62, 38], [158, 114, 78]],
        'acajou' => [[112, 40, 28], [178, 88, 66]],
        'palissandre' => [[60, 30, 40], [118, 70, 84]],
        'blanc' => [[238, 234, 225], [255, 255, 252]],
    ];

    /**
     * @param int    $lengthCm Longueur de la caisse en cm (148 à 280)
     * @param string $finish   Finition (ex. : « noir laqué brillant », « acajou verni »)
     */
    public function generate(int $lengthCm, string $finish): ReplacingFile
    {
        $width = self::WIDTH * self::SCALE;
        $height = self::HEIGHT * self::SCALE;

        $big = imagecreatetruecolor($width, $height);
        if (false === $big) {
            throw new \RuntimeException('GD : impossible de créer l\'image.');
        }

        // Fond épicéa, couleur de fond du site.
        imagefilledrectangle($big, 0, 0, $width, $height, $this->color($big, [238, 226, 198]));

        $length = (float) max(100, min(320, $lengthCm));
        [$body, $highlight] = $this->finishColors($finish);

        // Repère : x en cm vers la droite depuis le bord gauche de la caisse, y en cm vers le haut
        // depuis le devant de la caisse (le clavier est à y < 0). Centré en largeur, ancré en bas.
        $originX = ($width - self::CASE_WIDTH_CM * self::PX_PER_CM) / 2;
        $originY = $height * self::BASELINE - self::KEYBED_CM * self::PX_PER_CM;
        $toPx = static fn (float $x, float $y): array => [
            $originX + $x * self::PX_PER_CM,
            $originY - $y * self::PX_PER_CM,
        ];

        $w = self::CASE_WIDTH_CM;

        $outline = $this->outline(0.0, $w, 0.0, $length);
        $casePolygon = array_merge([[0.0, -self::KEYBED_CM], [$w, -self::KEYBED_CM]], array_reverse($outline));

        // Ombre portée plate et douce, décalée vers le bas et la droite.
        $shadow = $this->flatten($casePolygon, $toPx, 16, 20);
        imagefilledpolygon($big, $shadow, $this->color($big, [214, 200, 168]));
        $shadow = $this->flatten($casePolygon, $toPx, 8, 10);
        imagefilledpolygon($big, $shadow, $this->color($big, [203, 188, 154]));

        // Caisse.
        imagefilledpolygon($big, $this->flatten($casePolygon, $toPx), $this->color($big, $body));

        // Reflet de vernis : bande claire le long de la courbe de l'échine et du côté gauche.
        $this->drawHighlight($big, $length, $toPx, $highlight);

        // Intérieur : table d'harmonie visible (couvercle ouvert).
        $inner = $this->outline(6.0, $w - 6.0, 4.0, $length - 6.0);
        imagefilledpolygon($big, $this->flatten($inner, $toPx), $this->color($big, [196, 150, 92]));

        // Cadre en fonte bronze.
        $frame = $this->outline(13.0, $w - 13.0, 16.0, $length - 14.0);
        imagefilledpolygon($big, $this->flatten($frame, $toPx), $this->color($big, [201, 164, 82]));

        $this->drawStrings($big, $frame, $length, $toPx);
        $this->drawFrameBars($big, $frame, $length, $toPx);

        // Bloc clavier : planche, feutre rouge, touches.
        $this->drawKeyboard($big, $toPx, $body, $highlight);

        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if (false === $image) {
            throw new \RuntimeException('GD : impossible de créer l\'image.');
        }
        imagecopyresampled($image, $big, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, $width, $height);

        $path = sys_get_temp_dir().'/piano_'.bin2hex(random_bytes(6)).'.jpg';
        if (!imagejpeg($image, $path, 90)) {
            throw new \RuntimeException(sprintf('GD : écriture impossible dans « %s ».', $path));
        }

        return new ReplacingFile($path, true, true, true);
    }

    /**
     * @return array{0: array{int, int, int}, 1: array{int, int, int}}
     */
    private function finishColors(string $finish): array
    {
        $finish = mb_strtolower($finish);
        foreach (self::FINISHES as $keyword => $colors) {
            if (str_contains($finish, $keyword)) {
                return $colors;
            }
        }

        return self::FINISHES['noir'];
    }

    /**
     * Contour de l'aile (sens horaire en repère mathématique, depuis le devant gauche) : côté gauche
     * droit, échine courbe jusqu'à la queue arrondie, puis côté droit en « S » (la taille) qui
     * s'évase jusqu'au devant. Retourne des points [x, y] en cm, le devant (y = $y0) compris.
     *
     * @return list<array{float, float}>
     */
    private function outline(float $x0, float $x1, float $y0, float $y1): array
    {
        $w = $x1 - $x0;
        $l = $y1 - $y0;
        $pt = static fn (float $u, float $v): array => [$x0 + $u * $w, $y0 + $v * $l];

        $points = [$pt(0.0, 0.0), $pt(0.0, 0.74)];
        // Échine : grande courbe de la gauche vers la queue.
        $points = array_merge($points, $this->bezier($pt(0.0, 0.74), $pt(0.0, 0.93), $pt(0.22, 1.0), $pt(0.50, 1.0)));
        // Queue arrondie vers le côté droit.
        $points = array_merge($points, $this->bezier($pt(0.50, 1.0), $pt(0.70, 1.0), $pt(0.84, 0.90), $pt(0.80, 0.70)));
        // Taille (concave) puis évasement jusqu'au côté droit.
        $points = array_merge($points, $this->bezier($pt(0.80, 0.70), $pt(0.77, 0.52), $pt(1.0, 0.50), $pt(1.0, 0.22)));
        $points[] = $pt(1.0, 0.0);

        return $points;
    }

    /**
     * @param array{float, float} $p0
     * @param array{float, float} $p1
     * @param array{float, float} $p2
     * @param array{float, float} $p3
     *
     * @return list<array{float, float}>
     */
    private function bezier(array $p0, array $p1, array $p2, array $p3, int $steps = 40): array
    {
        $points = [];
        for ($i = 1; $i <= $steps; ++$i) {
            $t = $i / $steps;
            $mt = 1 - $t;
            $points[] = [
                $mt ** 3 * $p0[0] + 3 * $mt ** 2 * $t * $p1[0] + 3 * $mt * $t ** 2 * $p2[0] + $t ** 3 * $p3[0],
                $mt ** 3 * $p0[1] + 3 * $mt ** 2 * $t * $p1[1] + 3 * $mt * $t ** 2 * $p2[1] + $t ** 3 * $p3[1],
            ];
        }

        return $points;
    }

    /**
     * Convertit des points en cm en liste plate de pixels pour GD, avec un décalage éventuel.
     *
     * @param list<array{float, float}>                   $points
     * @param \Closure(float, float): array{float, float} $toPx
     *
     * @return list<int>
     */
    private function flatten(array $points, \Closure $toPx, int $dx = 0, int $dy = 0): array
    {
        $flat = [];
        foreach ($points as [$x, $y]) {
            [$px, $py] = $toPx($x, $y);
            $flat[] = (int) round($px) + $dx;
            $flat[] = (int) round($py) + $dy;
        }

        return $flat;
    }

    /**
     * Bande claire sur le côté gauche et l'échine, pour suggérer le vernis.
     *
     * @param \Closure(float, float): array{float, float} $toPx
     * @param array{int, int, int}                        $highlight
     */
    private function drawHighlight(\GdImage $image, float $length, \Closure $toPx, array $highlight): void
    {
        $path = $this->outline(1.6, self::CASE_WIDTH_CM - 1.6, 0.0, $length - 1.6);
        // Du côté gauche jusqu'au milieu de la queue : les 1 + 40 + ~20 premiers points.
        $path = \array_slice($path, 1, 2 + 40 + 24);
        $color = $this->color($image, $highlight);
        imagesetthickness($image, 7);
        for ($i = 1, $n = \count($path); $i < $n; ++$i) {
            [$ax, $ay] = $toPx($path[$i - 1][0], $path[$i - 1][1]);
            [$bx, $by] = $toPx($path[$i][0], $path[$i][1]);
            imageline($image, (int) round($ax), (int) round($ay), (int) round($bx), (int) round($by), $color);
        }
        imagesetthickness($image, 1);
    }

    /**
     * Cordes : fines lignes claires verticales, arrêtées au bord intérieur du cadre.
     *
     * @param list<array{float, float}>                   $frame
     * @param \Closure(float, float): array{float, float} $toPx
     */
    private function drawStrings(\GdImage $image, array $frame, float $length, \Closure $toPx): void
    {
        $color = $this->color($image, [244, 232, 186]);
        imagesetthickness($image, 3);
        $startY = 24.0;
        for ($x = 19.0; $x <= self::CASE_WIDTH_CM - 19.0; $x += 1.9) {
            // Fin de corde : on avance tant que le point reste dans le cadre (marge de 6 cm).
            $y = $startY;
            while ($y < $length && $this->inPolygon($frame, $x, $y + 0.5)) {
                $y += 0.5;
            }
            $y -= 6.0;
            if ($y <= $startY + 4) {
                continue;
            }
            [$ax, $ay] = $toPx($x, $startY);
            [$bx, $by] = $toPx($x, $y);
            imageline($image, (int) round($ax), (int) round($ay), (int) round($bx), (int) round($by), $color);
        }
        imagesetthickness($image, 1);
    }

    /**
     * Barres du cadre (renforts) et sommier en bronze foncé, par-dessus les cordes.
     *
     * @param list<array{float, float}>                   $frame
     * @param \Closure(float, float): array{float, float} $toPx
     */
    private function drawFrameBars(\GdImage $image, array $frame, float $length, \Closure $toPx): void
    {
        $dark = $this->color($image, [138, 106, 44]);
        $bronze = $this->color($image, [201, 164, 82]);

        // Sommier (côté clavier) : bande pleine.
        [$ax, $ay] = $toPx(16.0, 16.0);
        [$bx, $by] = $toPx(self::CASE_WIDTH_CM - 16.0, 23.0);
        imagefilledrectangle($image, (int) round($ax), (int) round($by), (int) round($bx), (int) round($ay), $dark);

        // Renforts transversaux, bornés aux limites du cadre.
        imagesetthickness($image, 14);
        foreach ([0.30, 0.55, 0.78] as $v) {
            $y = $length * $v;
            $left = 0.0;
            $right = self::CASE_WIDTH_CM;
            for ($x = 0.0; $x < self::CASE_WIDTH_CM; $x += 0.5) {
                if ($this->inPolygon($frame, $x, $y)) {
                    $left = $x + 1.5;
                    break;
                }
            }
            for ($x = self::CASE_WIDTH_CM; $x > 0.0; $x -= 0.5) {
                if ($this->inPolygon($frame, $x, $y)) {
                    $right = $x - 1.5;
                    break;
                }
            }
            if ($right > $left) {
                [$lx, $ly] = $toPx($left, $y);
                [$rx, $ry] = $toPx($right, $y);
                imageline($image, (int) round($lx), (int) round($ly), (int) round($rx), (int) round($ry), $dark);
            }
        }
        imagesetthickness($image, 1);
        // Liseré clair en haut du sommier : relief de la fonte.
        imageline($image, (int) round($ax), (int) round($by), (int) round($bx), (int) round($by), $bronze);
    }

    /**
     * Planche du clavier, feutre rouge et 52 touches blanches (88 touches) avec leurs touches noires.
     *
     * @param \Closure(float, float): array{float, float} $toPx
     * @param array{int, int, int}                        $body
     * @param array{int, int, int}                        $highlight
     */
    private function drawKeyboard(\GdImage $image, \Closure $toPx, array $body, array $highlight): void
    {
        $rect = function (float $x0, float $y0, float $x1, float $y1, int $color) use ($image, $toPx): void {
            [$ax, $ay] = $toPx($x0, $y1);
            [$bx, $by] = $toPx($x1, $y0);
            imagefilledrectangle($image, (int) round($ax), (int) round($ay), (int) round($bx), (int) round($by), $color);
        };

        $w = self::CASE_WIDTH_CM;
        $keysLeft = 14.5;
        $keysRight = $w - 14.5;

        // Planche de façade (fallboard) : bande de la couleur de la caisse, reflet léger.
        $rect(0.0, -4.0, $w, 0.0, $this->color($image, $body));
        $rect(1.0, -1.2, $w - 1.0, -0.5, $this->color($image, $highlight));
        // Feutre rouge derrière le clavier.
        $rect($keysLeft, -6.0, $keysRight, -4.0, $this->color($image, [142, 27, 43]));

        $ivory = $this->color($image, [248, 243, 230]);
        $edge = $this->color($image, [168, 160, 146]);
        $black = $this->color($image, [20, 17, 16]);
        $keyWidth = ($keysRight - $keysLeft) / 52;

        // Touches blanches : de y = -21 à y = -6 (profondeur 15 cm).
        $rect($keysLeft, -21.0, $keysRight, -6.0, $ivory);
        for ($i = 0; $i <= 52; ++$i) {
            $x = $keysLeft + $i * $keyWidth;
            [$ax, $ay] = $toPx($x, -6.0);
            [$bx, $by] = $toPx($x, -21.0);
            imageline($image, (int) round($ax), (int) round($ay), (int) round($bx), (int) round($by), $edge);
        }

        // Touches noires après les notes la, do, ré, fa, sol (la touche 0 est un la).
        // Positions des notes dans l'octave à partir de « la » : la=0, si=1, do=2, ré=3, mi=4, fa=5, sol=6.
        for ($i = 0; $i < 51; ++$i) {
            if (\in_array($i % 7, [1, 4], true)) {
                continue;
            }
            $x = $keysLeft + ($i + 1) * $keyWidth;
            $rect($x - $keyWidth * 0.3, -21.0, $x + $keyWidth * 0.3, -12.0, $black);
        }

        // Joues du clavier (parties latérales de la caisse) et bord avant.
        $rect(0.0, -24.0, $w, -21.0, $this->color($image, $body));
        $rect(0.0, -21.0, $keysLeft, -4.0, $this->color($image, $body));
        $rect($keysRight, -21.0, $w, -4.0, $this->color($image, $body));
    }

    /**
     * Test point-dans-polygone (lancer de rayon).
     *
     * @param list<array{float, float}> $polygon
     */
    private function inPolygon(array $polygon, float $x, float $y): bool
    {
        $inside = false;
        for ($i = 0, $n = \count($polygon), $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = $polygon[$i];
            [$xj, $yj] = $polygon[$j];
            if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi) {
                $inside = !$inside;
            }
        }

        return $inside;
    }

    /**
     * @param array{int, int, int} $rgb
     */
    private function color(\GdImage $image, array $rgb): int
    {
        return (int) imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);
    }
}
