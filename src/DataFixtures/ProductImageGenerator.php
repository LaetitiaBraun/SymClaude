<?php

declare(strict_types=1);

namespace App\DataFixtures;

use Vich\UploaderBundle\FileAbstraction\ReplacingFile;

/**
 * Aide DEV / TEST uniquement : dessine avec GD un piano à queue vu de trois quarts, couvercle relevé,
 * posé sur une scène sombre, et l'enregistre en JPEG.
 *
 * Le dessin est une petite scène 3D (cm) projetée par {@see PianoCamera} et tracée polygone par
 * polygone par {@see PianoCanvas}, du plus lointain au plus proche (algorithme du peintre) :
 * fond et ombre, pieds et lyre, couvercle, murs lointains, intérieur (cadre en fonte, cordes,
 * étouffoirs), murs proches, clavier, pupitre, béquille.
 *
 * Les données pilotent le dessin : la longueur de la caisse est celle du piano (la largeur reste
 * constante, comme sur un vrai piano) et le cadrage grossit légèrement les petits pianos pour qu'ils
 * restent bien présents dans l'image ; la couleur de la caisse suit la finition. Le rendu est
 * déterministe : il ne dépend que de la longueur et de la finition. Aucun texte, aucun téléchargement.
 *
 * Le dessin est fait sur un canevas trois fois plus grand puis réduit avec `imagecopyresampled`
 * (anticrénelage).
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
    /** Profondeur du clavier (touches et joues) devant la caisse, en cm. */
    private const KEYBED_CM = 24.0;
    /** Profondeur de la partie fixe du dessus, devant le couvercle, en cm. */
    private const FRONT_BOARD_CM = 30.0;
    /** Angle d'ouverture du couvercle, en degrés. */
    private const LID_ANGLE = 50.0;

    // Hauteurs en cm.
    private const Z_RIM_BOTTOM = 70.0;
    private const Z_RIM_TOP = 98.0;
    private const Z_KEYBED = 66.0;
    private const Z_KEYS = 74.0;
    private const Z_SOUNDBOARD = 88.0;
    private const Z_PLATE = 90.0;

    /** Lumière principale (direction horizontale, vers la source) et reflet dominant de la laque. */
    private const LIGHT = [0.3, -0.95];
    private const GLINT = [0.9, -0.42];

    /**
     * Couleurs de caisse [ton moyen, ton éclairé] selon un mot-clé de la finition (premier trouvé).
     *
     * @var array<string, array{0: array{int, int, int}, 1: array{int, int, int}}>
     */
    private const FINISHES = [
        'noir' => [[26, 24, 25], [82, 80, 90]],
        'ébène' => [[26, 24, 25], [82, 80, 90]],
        'ebene' => [[26, 24, 25], [82, 80, 90]],
        'noyer' => [[104, 68, 42], [176, 128, 88]],
        'acajou' => [[124, 44, 30], [196, 98, 72]],
        'palissandre' => [[72, 36, 46], [136, 82, 98]],
        'blanc' => [[226, 222, 212], [255, 255, 252]],
    ];

    /**
     * @param int    $lengthCm Longueur de la caisse en cm (148 à 280)
     * @param string $finish   Finition (ex. : « noir laqué brillant », « acajou verni »)
     */
    public function generate(int $lengthCm, string $finish): ReplacingFile
    {
        $length = (float) max(100, min(320, $lengthCm));
        $colors = $this->finishColors($finish);

        $width = self::WIDTH * self::SCALE;
        $height = self::HEIGHT * self::SCALE;
        $big = imagecreatetruecolor($width, $height);
        if (false === $big) {
            throw new \RuntimeException('GD : impossible de créer l\'image.');
        }
        imagealphablending($big, true);

        $camera = $this->fitCamera($length);
        $canvas = new PianoCanvas($big, $camera, self::SCALE);
        $plan = $this->casePlan($length);

        $this->drawBackground($big, $width, $height);
        $this->drawFloorShadow($canvas, $plan, $length);
        $this->drawLegsAndLyre($canvas, $camera, $colors, $length);
        $this->drawLid($canvas, $plan, $colors, $length);
        $this->drawFarWalls($canvas, $camera, $plan, $colors);
        $this->drawInterior($canvas, $plan, $length);
        $this->drawNearWalls($canvas, $camera, $plan, $colors);
        $this->drawFrontBoard($canvas, $plan, $colors);
        $this->drawKeyboard($canvas, $colors);
        $this->drawMusicDesk($canvas, $colors);
        $this->drawLidStick($canvas, $plan, $length);

        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if (false === $image) {
            throw new \RuntimeException('GD : impossible de créer l\'image.');
        }
        imagecopyresampled($image, $big, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, $width, $height);

        $path = sys_get_temp_dir().'/piano_'.bin2hex(random_bytes(6)).'.jpg';
        if (!imagejpeg($image, $path, 88)) {
            throw new \RuntimeException(\sprintf('GD : écriture impossible dans « %s ».', $path));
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

    // ------------------------------------------------------------------------------------------
    // Cadrage
    // ------------------------------------------------------------------------------------------

    /**
     * Caméra cadrée sur le piano : un grand piano de concert occupe presque toute la largeur, les petits
     * sont un peu agrandis (jusqu'à 20 %) sans jamais sortir du cadre.
     */
    private function fitCamera(float $length): PianoCamera
    {
        $reference = [self::CASE_WIDTH_CM / 2, $length * 0.45, 60.0];
        $unit = new PianoCamera(1.0, 0.0, 0.0, $reference);

        $bounds = $this->bounds($unit, $length);
        $referenceScale = $this->fitScale($this->bounds(new PianoCamera(1.0, 0.0, 0.0, [self::CASE_WIDTH_CM / 2, 274 * 0.45, 60.0]), 274.0));
        $small = max(0.0, min(1.0, (274.0 - $length) / 126.0));
        $scale = min($this->fitScale($bounds), $referenceScale * (1.0 + 0.20 * $small));

        $originX = self::WIDTH * self::SCALE / 2 - $scale * ($bounds[0] + $bounds[1]) / 2;
        $originY = self::HEIGHT * self::SCALE * 0.52 - $scale * ($bounds[2] + $bounds[3]) / 2;

        return new PianoCamera($scale, $originX, $originY, $reference);
    }

    /**
     * @param array{float, float, float, float} $bounds [xMin, xMax, yMin, yMax] à l'échelle 1
     */
    private function fitScale(array $bounds): float
    {
        $width = max(1.0, $bounds[1] - $bounds[0]);
        $height = max(1.0, $bounds[3] - $bounds[2]);

        return min(
            0.90 * self::WIDTH * self::SCALE / $width,
            0.90 * self::HEIGHT * self::SCALE / $height,
        );
    }

    /**
     * Boîte englobante à l'écran (échelle 1) des points extrêmes du piano.
     *
     * @return array{float, float, float, float}
     */
    private function bounds(PianoCamera $camera, float $length): array
    {
        $w = self::CASE_WIDTH_CM;
        $points = [
            [0.0, -self::KEYBED_CM, 0.0], [$w, -self::KEYBED_CM, 0.0], [$w * 0.4, $length - 26, 0.0],
            [$w, -self::KEYBED_CM, self::Z_RIM_TOP + 30],
        ];
        foreach ($this->casePlan($length) as [$x, $y]) {
            $points[] = [$x, $y, self::Z_RIM_BOTTOM];
            $points[] = [$x, $y, self::Z_RIM_TOP];
            $points[] = $this->liftLidPoint($x, $y);
        }

        $xs = [];
        $ys = [];
        foreach ($points as [$x, $y, $z]) {
            [$px, $py] = $camera->project($x, $y, $z);
            $xs[] = $px;
            $ys[] = $py;
        }

        return [min($xs), max($xs), min($ys), max($ys)];
    }

    // ------------------------------------------------------------------------------------------
    // Fond et ombre
    // ------------------------------------------------------------------------------------------

    /**
     * Fond de scène : mur sombre, sol plus clair, halo de projecteur. Calculé en petite taille puis agrandi
     * (le dégradé est lisse, inutile de le calculer pixel par pixel en pleine résolution).
     */
    private function drawBackground(\GdImage $big, int $width, int $height): void
    {
        $w = 200;
        $h = 150;
        $small = imagecreatetruecolor($w, $h);
        if (false === $small) {
            throw new \RuntimeException('GD : impossible de créer l\'image.');
        }

        $horizon = 0.56;
        for ($y = 0; $y < $h; ++$y) {
            $v = $y / ($h - 1);
            for ($x = 0; $x < $w; ++$x) {
                $u = $x / ($w - 1);
                $base = $v < $horizon
                    ? $this->mix([9, 8, 13], [30, 26, 33], $v / $horizon)
                    : $this->mix([30, 26, 30], [13, 11, 13], ($v - $horizon) / (1 - $horizon));
                // Raccord doux entre le mur et le sol.
                $base = $this->mix($base, [24, 21, 25], max(0.0, 1 - abs($v - $horizon) / 0.08) * 0.5);

                // Halo du projecteur derrière le piano, puis flaque de lumière au sol.
                $halo = exp(-((($u - 0.5) ** 2) / 0.10 + (($v - 0.40) ** 2) / 0.12));
                $pool = exp(-((($u - 0.5) ** 2) / 0.16 + (($v - 0.78) ** 2) / 0.012));
                $vignette = 1.0 - 0.55 * ((($u - 0.5) * 1.5) ** 2 + (($v - 0.5) * 1.2) ** 2);

                $r = ($base[0] + 62 * $halo + 46 * $pool) * $vignette;
                $g = ($base[1] + 52 * $halo + 38 * $pool) * $vignette;
                $b = ($base[2] + 40 * $halo + 28 * $pool) * $vignette;
                imagesetpixel($small, $x, $y, $this->pack($r, $g, $b));
            }
        }
        imagecopyresampled($big, $small, 0, 0, 0, 0, $width, $height, $w, $h);
    }

    /**
     * Ombre douce sous le piano : l'emprise de la caisse au sol, agrandie en couches de plus en plus
     * transparentes, plus un point plus dense sous chaque pied.
     *
     * @param list<array{float, float}> $plan
     */
    private function drawFloorShadow(PianoCanvas $canvas, array $plan, float $length): void
    {
        $cx = self::CASE_WIDTH_CM / 2;
        $cy = $length * 0.45;
        for ($i = 0; $i < 16; ++$i) {
            $grow = 1.30 - 0.0175 * $i;
            $points = [];
            foreach ($plan as [$x, $y]) {
                $points[] = [$cx + ($x - $cx) * $grow, $cy + ($y - $cy) * $grow - 6, 0.0];
            }
            $canvas->polygon($points, [0, 0, 0], 122);
        }
        foreach ($this->legPositions($length) as [$x, $y]) {
            for ($i = 0; $i < 4; ++$i) {
                $r = 14.0 - 3.0 * $i;
                $canvas->polygon($this->circle($x, $y, $r, 0.0, 14), [0, 0, 0], 112);
            }
        }
    }

    // ------------------------------------------------------------------------------------------
    // Pieds et lyre
    // ------------------------------------------------------------------------------------------

    /**
     * @return list<array{float, float}> pied avant côté graves, pied avant côté aigus, pied arrière
     */
    private function legPositions(float $length): array
    {
        $w = self::CASE_WIDTH_CM;

        return [[11.0, -12.0], [$w - 11.0, -12.0], [$w * 0.42, $length - 24.0]];
    }

    /**
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawLegsAndLyre(PianoCanvas $canvas, PianoCamera $camera, array $colors, float $length): void
    {
        $w = self::CASE_WIDTH_CM;
        $surface = fn (float $nx, float $ny, float $h): array => $this->lacquer($colors, $nx, $ny, $h);
        $brass = static fn (float $nx, float $ny, float $h): array => [
            (int) (150 + 80 * max(0.0, $nx * 0.5 - $ny * 0.6) + 20 * $h),
            (int) (112 + 70 * max(0.0, $nx * 0.5 - $ny * 0.6) + 20 * $h),
            (int) (48 + 50 * max(0.0, $nx * 0.5 - $ny * 0.6)),
        ];

        $drawLeg = static function (float $x, float $y) use ($canvas, $surface, $brass): void {
            // Pied carré fuselé, puis roulette de laiton.
            $canvas->prism($x, $y, 5.0, self::Z_RIM_BOTTOM + 2, 3.4 * \M_SQRT2, 5.8 * \M_SQRT2, 4, 45.0, $surface, 14);
            $canvas->prism($x, $y, 0.0, 5.0, 3.0, 3.6, 10, 0.0, $brass, 3);
        };

        $legs = [];
        foreach ($this->legPositions($length) as [$x, $y]) {
            $legs[] = [-$x * cos(deg2rad(38.0)) + $y * sin(deg2rad(38.0)), static fn () => $drawLeg($x, $y)];
        }

        // Lyre : deux poteaux, une traverse basse et trois pédales en laiton qui avancent vers le pianiste.
        $midX = $w / 2;
        $legs[] = [
            -$midX * cos(deg2rad(38.0)) + (-18.0) * sin(deg2rad(38.0)),
            function () use ($canvas, $surface, $midX, $colors): void {
                $canvas->prism($midX - 12, -16.0, 14.0, self::Z_KEYBED + 2, 2.6, 2.6, 4, 45.0, $surface, 4);
                $canvas->prism($midX + 12, -16.0, 14.0, self::Z_KEYBED + 2, 2.6, 2.6, 4, 45.0, $surface, 4);
                $canvas->box($midX - 15, -19.0, 10.0, $midX + 15, -13.0, 16.0, fn (string $face): array => $this->lacquer(
                    $colors,
                    'x' === $face ? 1.0 : 0.0,
                    'y' === $face ? -1.0 : 0.0,
                    'z' === $face ? 1.0 : 0.5,
                ), [226, 190, 110]);
                foreach ([-8.0, 0.0, 8.0] as $dx) {
                    $canvas->line([$midX + $dx, -16.0, 14.0], [$midX + $dx, -16.0, self::Z_KEYBED], [150, 118, 56], 1.2);
                    $canvas->box($midX + $dx - 2.8, -34.0, 5.0, $midX + $dx + 2.8, -15.0, 7.4, static fn (string $face): array => match ($face) {
                        'z' => [236, 202, 118],
                        'y' => [140, 104, 44],
                        default => [176, 138, 62],
                    }, [255, 236, 170]);
                }
            },
        ];

        usort($legs, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
        foreach ($legs as [, $draw]) {
            $draw();
        }
    }

    // ------------------------------------------------------------------------------------------
    // Caisse : contour et murs
    // ------------------------------------------------------------------------------------------

    /**
     * Emprise de la caisse sur le sol (sens horaire en repère mathématique) : côté des graves droit,
     * échine courbe jusqu'à la queue arrondie, puis côté des aigus en « S » qui s'évase jusqu'au devant.
     *
     * @return list<array{float, float}>
     */
    private function casePlan(float $length): array
    {
        return $this->outline(0.0, self::CASE_WIDTH_CM, 0.0, $length);
    }

    /**
     * @return list<array{float, float}>
     */
    private function outline(float $x0, float $x1, float $y0, float $y1): array
    {
        $w = $x1 - $x0;
        $l = $y1 - $y0;
        $pt = static fn (float $u, float $v): array => [$x0 + $u * $w, $y0 + $v * $l];

        $points = [$pt(0.0, 0.0), $pt(0.0, 0.74)];
        $points = array_merge($points, $this->bezier($pt(0.0, 0.74), $pt(0.0, 0.93), $pt(0.22, 1.0), $pt(0.50, 1.0)));
        $points = array_merge($points, $this->bezier($pt(0.50, 1.0), $pt(0.70, 1.0), $pt(0.84, 0.90), $pt(0.80, 0.70)));
        $points = array_merge($points, $this->bezier($pt(0.80, 0.70), $pt(0.77, 0.52), $pt(1.0, 0.50), $pt(1.0, 0.22)));
        $points[] = $pt(1.0, 0.0);

        return $points;
    }

    /**
     * Murs lointains : on voit leur face intérieure (et la tranche du dessus), derrière l'intérieur.
     *
     * @param list<array{float, float}>                               $plan
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawFarWalls(PianoCanvas $canvas, PianoCamera $camera, array $plan, array $colors): void
    {
        $inner = $this->inset($plan, 3.5);
        $segments = $this->segments($plan, $inner, $camera, false);
        foreach ($segments as $s) {
            $this->drawWallSegment($canvas, $s, $colors, true);
            $this->drawRimTop($canvas, $s, $colors);
        }
    }

    /**
     * Murs proches : face extérieure laquée avec reflets, puis tranche du dessus.
     *
     * @param list<array{float, float}>                               $plan
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawNearWalls(PianoCanvas $canvas, PianoCamera $camera, array $plan, array $colors): void
    {
        $inner = $this->inset($plan, 3.5);
        foreach ($this->segments($plan, $inner, $camera, true) as $s) {
            $this->drawWallSegment($canvas, $s, $colors, false);
            $this->drawRimTop($canvas, $s, $colors);
        }
    }

    /**
     * Segments du contour qui font face (ou tournent le dos) à la caméra, du plus lointain au plus proche.
     *
     * @param list<array{float, float}> $plan
     * @param list<array{float, float}> $inner
     *
     * @return list<array{a: array{float, float}, b: array{float, float}, ia: array{float, float}, ib: array{float, float}, n: array{float, float}}>
     */
    private function segments(array $plan, array $inner, PianoCamera $camera, bool $facing): array
    {
        [$vx, $vy] = $camera->towardViewer();
        $sign = $this->area($plan) < 0 ? 1.0 : -1.0;
        $segments = [];
        for ($i = 0, $n = \count($plan); $i < $n; ++$i) {
            $j = ($i + 1) % $n;
            $dx = $plan[$j][0] - $plan[$i][0];
            $dy = $plan[$j][1] - $plan[$i][1];
            $len = hypot($dx, $dy);
            if ($len < 1e-6) {
                continue;
            }
            $normal = [-$dy / $len * $sign, $dx / $len * $sign];
            if (($normal[0] * $vx + $normal[1] * $vy > 0.0) !== $facing) {
                continue;
            }
            $depth = -($plan[$i][0] + $plan[$j][0]) / 2 * $vx + ($plan[$i][1] + $plan[$j][1]) / 2 * -$vy;
            $segments[] = [
                'depth' => $depth,
                'a' => $plan[$i], 'b' => $plan[$j], 'ia' => $inner[$i], 'ib' => $inner[$j], 'n' => $normal,
            ];
        }
        usort($segments, static fn (array $p, array $q): int => $q['depth'] <=> $p['depth']);

        return array_map(
            static fn (array $s): array => ['a' => $s['a'], 'b' => $s['b'], 'ia' => $s['ia'], 'ib' => $s['ib'], 'n' => $s['n']],
            $segments,
        );
    }

    /**
     * @param array{a: array{float, float}, b: array{float, float}, ia: array{float, float}, ib: array{float, float}, n: array{float, float}} $s
     * @param array{0: array{int, int, int}, 1: array{int, int, int}}                                                                         $colors
     */
    private function drawWallSegment(PianoCanvas $canvas, array $s, array $colors, bool $inside): void
    {
        $bottom = $inside ? self::Z_SOUNDBOARD - 4 : self::Z_RIM_BOTTOM;
        $strips = 16;
        [$a, $b] = $inside ? [$s['ia'], $s['ib']] : [$s['a'], $s['b']];
        [$nx, $ny] = $inside ? [-$s['n'][0], -$s['n'][1]] : $s['n'];
        for ($k = 0; $k < $strips; ++$k) {
            $h0 = $k / $strips;
            $h1 = ($k + 1) / $strips;
            $z0 = $bottom + (self::Z_RIM_TOP - $bottom) * $h0;
            $z1 = $bottom + (self::Z_RIM_TOP - $bottom) * $h1;
            $rgb = $inside
                ? $this->mix($this->scaleColor($colors[0], 0.28), $this->scaleColor($colors[1], 0.5), 0.35 + 0.35 * $h0 + 0.1 * (0.5 + 0.5 * ($nx * self::LIGHT[0] + $ny * self::LIGHT[1])))
                : $this->lacquer($colors, $nx, $ny, ($h0 + $h1) / 2);
            $canvas->polygon([[$a[0], $a[1], $z0], [$b[0], $b[1], $z0], [$b[0], $b[1], $z1], [$a[0], $a[1], $z1]], $rgb);
        }
    }

    /**
     * Tranche du dessus de la caisse (épaisseur de la ceinture) : arête éclairée.
     *
     * @param array{a: array{float, float}, b: array{float, float}, ia: array{float, float}, ib: array{float, float}, n: array{float, float}} $s
     * @param array{0: array{int, int, int}, 1: array{int, int, int}}                                                                         $colors
     */
    private function drawRimTop(PianoCanvas $canvas, array $s, array $colors): void
    {
        $z = self::Z_RIM_TOP;
        $top = $this->mix($colors[1], [255, 250, 240], 0.45);
        $canvas->polygon([[$s['a'][0], $s['a'][1], $z], [$s['b'][0], $s['b'][1], $z], [$s['ib'][0], $s['ib'][1], $z], [$s['ia'][0], $s['ia'][1], $z]], $top);
    }

    /**
     * Couleur de laque : ton selon l'orientation de la face, bande de reflet (boîte à lumière) vers les
     * deux tiers de la hauteur, arête claire en haut, reflet du sol sombre en bas.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     *
     * @return array{int, int, int}
     */
    private function lacquer(array $colors, float $nx, float $ny, float $h): array
    {
        $light = max(-1.0, min(1.0, $nx * self::LIGHT[0] + $ny * self::LIGHT[1]));
        $t = 0.5 + 0.5 * $light;
        $t = max(0.0, min(1.0, $t * (0.82 + 0.3 * $h) - 0.1 * (1 - $h) ** 2));

        $dark = $this->scaleColor($colors[0], 0.45);
        $rgb = $t < 0.5
            ? $this->mix($dark, $colors[0], $t * 2)
            : $this->mix($colors[0], $colors[1], ($t - 0.5) * 2);

        $glint = max(0.0, $nx * self::GLINT[0] + $ny * self::GLINT[1]) ** 6;
        $band = exp(-((($h - 0.66) / 0.09) ** 2)) * (0.10 + 0.9 * $glint);
        $edge = max(0.0, ($h - 0.9) / 0.1) * 0.5;
        $rgb = $this->mix($rgb, [255, 250, 242], min(0.95, $band * 0.8 + $edge));

        return $this->mix($rgb, [0, 0, 0], max(0.0, 0.2 - $h) / 0.2 * 0.35);
    }

    // ------------------------------------------------------------------------------------------
    // Couvercle
    // ------------------------------------------------------------------------------------------

    /**
     * Point du couvercle ouvert : le couvercle tourne autour de la charnière, le long du côté des graves.
     *
     * @return array{float, float, float}
     */
    private function liftLidPoint(float $x, float $y): array
    {
        $beta = deg2rad(self::LID_ANGLE);

        return [$x * cos($beta), $y, self::Z_RIM_TOP + $x * sin($beta)];
    }

    /**
     * Dessous du couvercle (seule face visible), bandes de dégradé de la charnière au bord libre,
     * reflet doré du cadre, tranche éclairée.
     *
     * @param list<array{float, float}>                               $plan
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawLid(PianoCanvas $canvas, array $plan, array $colors, float $length): void
    {
        $w = self::CASE_WIDTH_CM;
        $lid = $this->clip($plan, 1, self::FRONT_BOARD_CM, null);
        $bands = 40;
        for ($i = 0; $i < $bands; ++$i) {
            $u0 = $w * $i / $bands;
            $u1 = $w * ($i + 1) / $bands;
            $piece = $this->clip($this->clip($lid, 0, $u0, null), 0, null, $u1);
            if (\count($piece) < 3) {
                continue;
            }
            $u = ($i + 0.5) / $bands;
            $t = 0.22 + 0.38 * $u;
            $rgb = $t < 0.5 ? $this->mix($this->scaleColor($colors[0], 0.45), $colors[0], $t * 2) : $this->mix($colors[0], $colors[1], ($t - 0.5) * 2);
            $rgb = $this->mix($rgb, [214, 168, 92], 0.14 * (1 - $u));
            $rgb = $this->mix($rgb, [255, 250, 242], 0.62 * exp(-((($u - 0.68) / 0.07) ** 2)) + 0.18 * exp(-((($u - 0.3) / 0.05) ** 2)));
            $canvas->polygon(array_map(fn (array $p): array => $this->liftLidPoint($p[0], $p[1]), $piece), $rgb);
        }

        // Tranche du couvercle : liseré clair sur le pourtour, sauf le long de la charnière.
        $edge = $this->mix($colors[1], [255, 250, 240], 0.55);
        $outline = array_map(fn (array $p): array => $this->liftLidPoint($p[0], $p[1]), $lid);
        for ($i = 0, $n = \count($outline); $i < $n; ++$i) {
            $a = $lid[$i];
            $b = $lid[($i + 1) % $n];
            if ($a[0] < 0.5 && $b[0] < 0.5) {
                continue;
            }
            $canvas->line($outline[$i], $outline[($i + 1) % $n], $edge, 1.8);
        }
    }

    /**
     * Béquille : un montant sombre posé sur la ceinture, côté des aigus, qui soutient le couvercle.
     *
     * @param list<array{float, float}> $plan
     */
    private function drawLidStick(PianoCanvas $canvas, array $plan, float $length): void
    {
        $y = $length * 0.40;
        $xMax = 0.0;
        for ($x = self::CASE_WIDTH_CM; $x > 0.0; $x -= 0.5) {
            if ($this->inPolygon($plan, $x, $y)) {
                $xMax = $x;
                break;
            }
        }
        $foot = [$xMax - 2.0, $y, self::Z_RIM_TOP + 1.0];
        $top = $this->liftLidPoint($xMax * 0.80, $y);
        $canvas->line($foot, $top, [24, 18, 14], 3.4);
        $canvas->line($foot, $top, [150, 112, 70], 1.2);
        $canvas->line($top, [$top[0], $top[1], $top[2] - 0.0], [24, 18, 14], 4.0);
    }

    // ------------------------------------------------------------------------------------------
    // Intérieur
    // ------------------------------------------------------------------------------------------

    /**
     * Table d'harmonie, cadre en fonte doré avec ouvertures rondes et renforts, cordes, chevalet, étouffoirs.
     *
     * @param list<array{float, float}> $plan
     */
    private function drawInterior(PianoCanvas $canvas, array $plan, float $length): void
    {
        $w = self::CASE_WIDTH_CM;
        $board = $this->inset($plan, 3.5);
        $canvas->polygon($this->lift($board, self::Z_SOUNDBOARD), [150, 104, 62]);

        // Cadre en fonte : bandes de dégradé du côté des graves (sombre) vers celui des aigus (clair).
        $plate = $this->inset($plan, 9.0);
        $bands = 12;
        for ($i = 0; $i < $bands; ++$i) {
            $piece = $this->clip($this->clip($plate, 0, $w * $i / $bands, null), 0, null, $w * ($i + 1) / $bands);
            if (\count($piece) < 3) {
                continue;
            }
            $u = ($i + 0.5) / $bands;
            $rgb = $this->mix([138, 100, 42], [232, 194, 104], 0.15 + 0.7 * $u);
            $rgb = $this->mix($rgb, [255, 238, 176], 0.5 * exp(-((($u - 0.72) / 0.07) ** 2)));
            $canvas->polygon($this->lift($piece, self::Z_PLATE), $rgb);
        }
        $canvas->outline($this->lift($plate, self::Z_PLATE + 0.2), [255, 232, 160], 0.8);

        // Renforts transversaux, avec ouvertures rondes dans les intervalles.
        $struts = [0.30, 0.52, 0.72];
        foreach ($struts as $fraction) {
            $y = $length * $fraction;
            $piece = $this->clip($this->clip($plate, 1, $y - 3.5, null), 1, null, $y + 3.5);
            $canvas->polygon($this->lift($piece, self::Z_PLATE + 0.3), [128, 94, 40]);
            $canvas->line([$this->minX($plate, $y - 3.5), $y - 3.5, self::Z_PLATE + 0.4], [$this->maxX($plate, $y - 3.5), $y - 3.5, self::Z_PLATE + 0.4], [244, 212, 128], 0.8);
        }
        $edges = [self::FRONT_BOARD_CM + 4, ...array_map(static fn (float $f): float => $length * $f, $struts), $length * 0.9];
        for ($k = 0; $k < \count($edges) - 1; ++$k) {
            $mid = ($edges[$k] + $edges[$k + 1]) / 2;
            $gap = $edges[$k + 1] - $edges[$k] - 8;
            $xa = $this->minX($plate, $mid);
            $xb = $this->maxX($plate, $mid);
            foreach ([0.33, 0.67] as $f) {
                $radius = min(0.17 * ($xb - $xa), $gap / 2 - 1, 11.0);
                if ($radius < 3.0) {
                    continue;
                }
                $canvas->polygon($this->circle($xa + ($xb - $xa) * $f, $mid, $radius, self::Z_PLATE + 0.5, 22), [104, 66, 36]);
                $canvas->polygon($this->circle($xa + ($xb - $xa) * $f, $mid, $radius * 0.86, self::Z_PLATE + 0.55, 22), [140, 96, 56]);
            }
        }

        $this->drawStrings($canvas, $plate, $length);
        $this->drawDampers($canvas, $plate);
    }

    /**
     * @param list<array{float, float}> $plate
     */
    private function drawStrings(PianoCanvas $canvas, array $plate, float $length): void
    {
        $w = self::CASE_WIDTH_CM;
        $start = self::FRONT_BOARD_CM + 3;
        $z = self::Z_PLATE + 0.8;
        $ends = [];
        for ($x = 19.0; $x <= $w - 19.0; $x += 2.4) {
            $y = $start;
            while ($y < $length && $this->inPolygon($plate, $x, $y + 0.5)) {
                $y += 0.5;
            }
            $y -= 7.0;
            if ($y <= $start + 6) {
                continue;
            }
            $bass = $x < 44.0;
            $canvas->line([$x, $start, $z], [$x, $y, $z], $bass ? [196, 120, 64] : [250, 246, 232], $bass ? 1.1 : 0.7);
            $ends[] = [$x, $y, $z + 0.4];
        }
        // Chevalet : trait épais en bois sombre le long de l'extrémité des cordes.
        for ($i = 1, $n = \count($ends); $i < $n; ++$i) {
            $canvas->line($ends[$i - 1], $ends[$i], [84, 52, 30], 2.4);
            $canvas->line($ends[$i - 1], $ends[$i], [196, 150, 96], 0.7);
        }
    }

    /**
     * Rangée d'étouffoirs : petits blocs de feutre rouge au-dessus des cordes.
     *
     * @param list<array{float, float}> $plate
     */
    private function drawDampers(PianoCanvas $canvas, array $plate): void
    {
        $w = self::CASE_WIDTH_CM;
        $y0 = self::FRONT_BOARD_CM + 7;
        for ($x = 21.0; $x <= $w - 24.0; $x += 3.1) {
            if (!$this->inPolygon($plate, $x, $y0 + 6)) {
                continue;
            }
            $canvas->box($x, $y0, self::Z_PLATE + 0.8, $x + 2.4, $y0 + 6.0, self::Z_PLATE + 5.2, static fn (string $face): array => match ($face) {
                'z' => [196, 38, 52],
                'y' => [132, 20, 34],
                default => [96, 14, 26],
            });
        }
    }

    // ------------------------------------------------------------------------------------------
    // Devant : dessus fixe, clavier, pupitre
    // ------------------------------------------------------------------------------------------

    /**
     * Partie fixe du dessus (devant le couvercle relevé).
     *
     * @param list<array{float, float}>                               $plan
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawFrontBoard(PianoCanvas $canvas, array $plan, array $colors): void
    {
        $w = self::CASE_WIDTH_CM;
        $front = $this->clip($plan, 1, null, self::FRONT_BOARD_CM);
        $bands = 8;
        for ($i = 0; $i < $bands; ++$i) {
            $piece = $this->clip($this->clip($front, 0, $w * $i / $bands, null), 0, null, $w * ($i + 1) / $bands);
            if (\count($piece) < 3) {
                continue;
            }
            $u = ($i + 0.5) / $bands;
            $t = 0.55 + 0.3 * $u;
            // $t reste dans [0,55 ; 0,85] : seul le dégradé de la couleur de base vers la seconde s'applique.
            $rgb = $this->mix($colors[0], $colors[1], ($t - 0.5) * 2);
            $rgb = $this->mix($rgb, [255, 250, 242], 0.5 * exp(-((($u - 0.6) / 0.09) ** 2)));
            $canvas->polygon($this->lift($piece, self::Z_RIM_TOP + 0.1), $rgb);
        }
        $edge = $this->mix($colors[1], [255, 250, 240], 0.55);
        $canvas->line([0.0, self::FRONT_BOARD_CM, self::Z_RIM_TOP + 0.2], [$this->maxX($front, self::FRONT_BOARD_CM - 0.5), self::FRONT_BOARD_CM, self::Z_RIM_TOP + 0.2], $edge, 1.4);
    }

    /**
     * Clavier : caisse du clavier, joue gauche, 52 touches blanches et 36 noires groupées par 2 et 3,
     * feutre rouge, puis joue droite (plus proche de la caméra, elle recouvre le bout du clavier).
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawKeyboard(PianoCanvas $canvas, array $colors): void
    {
        $w = self::CASE_WIDTH_CM;
        $depth = self::KEYBED_CM;
        $cheek = 13.5;
        $face = fn (float $light, float $h = 0.5): \Closure => fn (string $f): array => $this->lacquer(
            $colors,
            'x' === $f ? 1.0 : 0.0,
            'y' === $f ? -1.0 : ('z' === $f ? 0.0 : 0.3),
            'z' === $f ? 1.0 : $h,
        );

        // Caisse du clavier et joue gauche.
        $canvas->box(0.0, -$depth, self::Z_KEYBED, $w, 0.0, self::Z_KEYS, $face(0.5, 0.4), $this->mix($colors[1], [255, 250, 240], 0.5));
        $canvas->box(0.0, -$depth, self::Z_KEYBED, $cheek, -0.5, self::Z_RIM_TOP - 1.5, $face(0.5, 0.6), $this->mix($colors[1], [255, 250, 240], 0.5));

        // Feutre rouge au pied de la planche de façade.
        $canvas->box($cheek, -2.6, self::Z_KEYS, $w - $cheek, -0.3, self::Z_KEYS + 3.4, static fn (string $f): array => 'z' === $f ? [176, 30, 46] : [124, 18, 32]);

        $keysLeft = $cheek;
        $keysRight = $w - $cheek;
        $keyWidth = ($keysRight - $keysLeft) / 52;
        $front = -$depth + 1.5;
        $back = -3.4;

        // Touches blanches : un bloc d'ivoire, séparé par de fins traits.
        $canvas->box($keysLeft, $front, self::Z_KEYS - 2.0, $keysRight, $back, self::Z_KEYS + 1.4, static fn (string $f): array => match ($f) {
            'z' => [250, 246, 234],
            'y' => [222, 216, 202],
            default => [200, 194, 180],
        });
        for ($i = 1; $i < 52; ++$i) {
            $x = $keysLeft + $i * $keyWidth;
            $canvas->line([$x, $front, self::Z_KEYS + 1.4], [$x, $back, self::Z_KEYS + 1.4], [176, 168, 152], 0.8);
            $canvas->line([$x, $front, self::Z_KEYS - 2.0], [$x, $front, self::Z_KEYS + 1.4], [170, 162, 146], 0.8);
        }

        // Touches noires après la, do, ré, fa, sol (la première touche blanche est un la).
        for ($i = 0; $i < 51; ++$i) {
            if (\in_array($i % 7, [1, 4], true)) {
                continue;
            }
            $x = $keysLeft + ($i + 1) * $keyWidth;
            $canvas->box($x - 0.7, $back - 10.0, self::Z_KEYS + 1.4, $x + 0.7, $back, self::Z_KEYS + 4.6, static fn (string $f): array => match ($f) {
                'z' => [58, 54, 56],
                'y' => [18, 16, 17],
                default => [30, 27, 28],
            }, [120, 116, 120]);
        }

        // Joue droite, côté des aigus.
        $canvas->box($w - $cheek, -$depth, self::Z_KEYBED, $w, -0.5, self::Z_RIM_TOP - 1.5, $face(0.5, 0.6), $this->mix($colors[1], [255, 250, 240], 0.5));
    }

    /**
     * Pupitre : panneau incliné qui se lit de face, posé sur la partie fixe du dessus.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawMusicDesk(PianoCanvas $canvas, array $colors): void
    {
        $w = self::CASE_WIDTH_CM;
        $x0 = 34.0;
        $x1 = $w - 34.0;
        $z = self::Z_RIM_TOP;
        $rgb = $this->mix($colors[0], $colors[1], 0.55);
        $canvas->polygon([[$x0, 2.0, $z + 2], [$x1, 2.0, $z + 2], [$x1, 9.0, $z + 25], [$x0, 9.0, $z + 25]], $this->scaleColor($rgb, 0.8));
        // Reflet vertical sur le panneau et arête haute.
        $canvas->polygon([[$x0 + 40, 2.3, $z + 3], [$x0 + 48, 2.3, $z + 3], [$x0 + 48, 8.6, $z + 24], [$x0 + 40, 8.6, $z + 24]], $this->mix($rgb, [255, 250, 242], 0.25));
        $canvas->line([$x0, 9.0, $z + 25], [$x1, 9.0, $z + 25], $this->mix($colors[1], [255, 250, 240], 0.6), 1.4);
        $canvas->box($x0 - 1.5, 0.5, $z, $x1 + 1.5, 4.5, $z + 2.6, fn (string $f): array => $this->lacquer($colors, 0.3, -0.9, 'z' === $f ? 1.0 : 0.5), $this->mix($colors[1], [255, 250, 240], 0.6));
    }

    // ------------------------------------------------------------------------------------------
    // Géométrie
    // ------------------------------------------------------------------------------------------

    /**
     * @param list<array{float, float}> $points
     *
     * @return list<array{float, float, float}>
     */
    private function lift(array $points, float $z): array
    {
        return array_map(static fn (array $p): array => [$p[0], $p[1], $z], $points);
    }

    /**
     * @return list<array{float, float, float}>
     */
    private function circle(float $x, float $y, float $radius, float $z, int $steps): array
    {
        $points = [];
        for ($i = 0; $i < $steps; ++$i) {
            $a = 2 * \M_PI * $i / $steps;
            $points[] = [$x + $radius * cos($a), $y + $radius * sin($a), $z];
        }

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
    private function bezier(array $p0, array $p1, array $p2, array $p3, int $steps = 36): array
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
     * @param list<array{float, float}> $polygon
     */
    private function area(array $polygon): float
    {
        $sum = 0.0;
        for ($i = 0, $n = \count($polygon); $i < $n; ++$i) {
            $j = ($i + 1) % $n;
            $sum += $polygon[$i][0] * $polygon[$j][1] - $polygon[$j][0] * $polygon[$i][1];
        }

        return $sum / 2;
    }

    /**
     * Polygone rétréci vers l'intérieur de $distance (décalage des sommets le long de la bissectrice).
     * Garde le même nombre de sommets, dans le même ordre.
     *
     * @param list<array{float, float}> $polygon
     *
     * @return list<array{float, float}>
     */
    private function inset(array $polygon, float $distance): array
    {
        $n = \count($polygon);
        $sign = $this->area($polygon) < 0 ? 1.0 : -1.0;
        $normals = [];
        for ($i = 0; $i < $n; ++$i) {
            $j = ($i + 1) % $n;
            $dx = $polygon[$j][0] - $polygon[$i][0];
            $dy = $polygon[$j][1] - $polygon[$i][1];
            $len = max(1e-9, hypot($dx, $dy));
            $normals[$i] = [-$dy / $len * $sign, $dx / $len * $sign];
        }

        $result = [];
        for ($i = 0; $i < $n; ++$i) {
            $p = $normals[($i + $n - 1) % $n];
            $q = $normals[$i];
            $mx = $p[0] + $q[0];
            $my = $p[1] + $q[1];
            $len = max(1e-9, hypot($mx, $my));
            $mx /= $len;
            $my /= $len;
            $factor = $distance / max(0.5, $mx * $q[0] + $my * $q[1]);
            $result[] = [$polygon[$i][0] - $mx * $factor, $polygon[$i][1] - $my * $factor];
        }

        return $result;
    }

    /**
     * Découpe un polygone (Sutherland-Hodgman) selon l'axe 0 (x) ou 1 (y), entre deux bornes facultatives.
     *
     * @param list<array{float, float}> $polygon
     *
     * @return list<array{float, float}>
     */
    private function clip(array $polygon, int $axis, ?float $min, ?float $max): array
    {
        foreach ([[$min, true], [$max, false]] as [$value, $keepAbove]) {
            if (null === $value) {
                continue;
            }
            $out = [];
            $n = \count($polygon);
            for ($i = 0; $i < $n; ++$i) {
                $cur = $polygon[$i];
                $prev = $polygon[($i + $n - 1) % $n];
                $curIn = $keepAbove ? $cur[$axis] >= $value : $cur[$axis] <= $value;
                $prevIn = $keepAbove ? $prev[$axis] >= $value : $prev[$axis] <= $value;
                if ($curIn !== $prevIn) {
                    $t = ($value - $prev[$axis]) / ($cur[$axis] - $prev[$axis]);
                    $out[] = [$prev[0] + $t * ($cur[0] - $prev[0]), $prev[1] + $t * ($cur[1] - $prev[1])];
                }
                if ($curIn) {
                    $out[] = $cur;
                }
            }
            $polygon = $out;
            if ([] === $polygon) {
                break;
            }
        }

        return $polygon;
    }

    /**
     * @param list<array{float, float}> $polygon
     */
    private function minX(array $polygon, float $y): float
    {
        for ($x = 0.0; $x < self::CASE_WIDTH_CM; $x += 0.5) {
            if ($this->inPolygon($polygon, $x, $y)) {
                return $x;
            }
        }

        return 0.0;
    }

    /**
     * @param list<array{float, float}> $polygon
     */
    private function maxX(array $polygon, float $y): float
    {
        for ($x = self::CASE_WIDTH_CM; $x > 0.0; $x -= 0.5) {
            if ($this->inPolygon($polygon, $x, $y)) {
                return $x;
            }
        }

        return self::CASE_WIDTH_CM;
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

    // ------------------------------------------------------------------------------------------
    // Couleurs
    // ------------------------------------------------------------------------------------------

    /**
     * @param array{int, int, int} $a
     * @param array{int, int, int} $b
     *
     * @return array{int, int, int}
     */
    private function mix(array $a, array $b, float $t): array
    {
        $t = max(0.0, min(1.0, $t));

        return [
            (int) round($a[0] + ($b[0] - $a[0]) * $t),
            (int) round($a[1] + ($b[1] - $a[1]) * $t),
            (int) round($a[2] + ($b[2] - $a[2]) * $t),
        ];
    }

    /**
     * @param array{int, int, int} $rgb
     *
     * @return array{int, int, int}
     */
    private function scaleColor(array $rgb, float $factor): array
    {
        return [
            (int) max(0, min(255, round($rgb[0] * $factor))),
            (int) max(0, min(255, round($rgb[1] * $factor))),
            (int) max(0, min(255, round($rgb[2] * $factor))),
        ];
    }

    private function pack(float $r, float $g, float $b): int
    {
        return ((int) max(0, min(255, $r)) << 16) | ((int) max(0, min(255, $g)) << 8) | (int) max(0, min(255, $b));
    }
}
