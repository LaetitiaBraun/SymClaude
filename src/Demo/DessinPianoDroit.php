<?php

declare(strict_types=1);

namespace App\Demo;

/**
 * Dessine avec GD un piano droit vu de trois quarts, côté des aigus, clavier ouvert et couvercle fermé.
 *
 * Même principe que {@see ProductImageGenerator} pour le piano à queue : petite scène 3D en cm,
 * projetée par {@see PianoCamera}, tracée du plus lointain au plus proche (algorithme du peintre) sur
 * un canevas suréchantillonné fourni par l'appelant. Le fond, la laque, les finitions et le clavier
 * viennent de {@see DessinCommun}.
 *
 * Seule la hauteur varie : la largeur, la profondeur, le clavier et les pédales sont constants, comme
 * sur un vrai piano. Sous 112 cm (piano console), le clavier repose sur deux pieds ; à partir de
 * 112 cm (piano d'étude, de studio), sur deux consoles posées sur des sabots. Aucun texte.
 */
final class DessinPianoDroit
{
    /** Largeur de la caisse en cm (x de 0 à 150). */
    private const WIDTH_CM = 150.0;
    /** Profondeur de la caisse en cm (y de 0 à 38). */
    private const DEPTH_CM = 38.0;
    /** Profondeur du clavier en saillie devant la caisse, en cm. */
    private const KEYBED_CM = 24.0;
    /** Épaisseur des flancs de la caisse, en cm. */
    private const SIDE_CM = 6.0;
    /** Épaisseur des joues (bras) du clavier, en cm. */
    private const CHEEK_CM = 7.0;
    /** Largeur réservée aux joues de chaque côté du clavier (joue + fente sombre), en cm. */
    private const KEYS_MARGIN_CM = 8.5;
    /** Hauteur du haut des joues du clavier, en cm. */
    private const Z_CHEEK_TOP = 84.0;
    /** Épaisseur du couvercle supérieur, en cm. */
    private const LID_CM = 4.0;
    /** Hauteur sous laquelle le piano est une console sur pieds, en cm. */
    private const CONSOLE_BELOW_CM = 112.0;
    /** Hauteur de référence du cadrage (piano droit de studio), en cm. */
    private const REFERENCE_HEIGHT_CM = 135.0;

    /** Orientation de la caméra : vue surtout de face (clavier, pupitre, pédales), un peu côté aigus, plongée légère. */
    private const AZIMUTH = 40.0;
    private const TILT = 14.0;

    /**
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    public function draw(\GdImage $big, float $height, array $colors): void
    {
        $height = max(100.0, min(140.0, $height));
        $camera = $this->fitCamera($height);
        $canvas = new PianoCanvas($big, $camera, DessinCommun::SCALE);

        DessinCommun::drawBackground($big, DessinCommun::WIDTH * DessinCommun::SCALE, DessinCommun::HEIGHT * DessinCommun::SCALE);
        $this->drawFloorShadow($canvas);
        $this->drawLeftSide($canvas, $colors, $height);
        $this->drawFront($canvas, $colors, $height);
        $this->drawRightSide($canvas, $colors, $height);
        $this->drawPedals($canvas, $colors);
        $this->drawSupports($canvas, $colors, $height);
        DessinCommun::drawKeyboard($canvas, $colors, self::WIDTH_CM, self::KEYBED_CM, self::Z_CHEEK_TOP, self::KEYS_MARGIN_CM, true);
        $this->drawCheeks($canvas, $colors);
        $this->drawMusicDesk($canvas, $colors, $height);
        $this->drawLid($canvas, $colors, $height);
    }

    // ------------------------------------------------------------------------------------------
    // Cadrage
    // ------------------------------------------------------------------------------------------

    /**
     * Caméra cadrée sur le piano : l'échelle d'un piano de 135 cm sert de référence, les plus petits sont
     * agrandis de 10 % au plus, sans jamais sortir du cadre (marge de 5 %).
     */
    private function fitCamera(float $height): PianoCamera
    {
        $reference = static fn (float $h): array => [self::WIDTH_CM / 2, self::DEPTH_CM / 2, $h * 0.5];
        $make = static fn (float $h, float $scale, float $ox, float $oy): PianoCamera => new PianoCamera($scale, $ox, $oy, $reference($h), self::AZIMUTH, self::TILT);

        $bounds = $this->bounds($make($height, 1.0, 0.0, 0.0), $height);
        $referenceScale = $this->fitScale($this->bounds($make(self::REFERENCE_HEIGHT_CM, 1.0, 0.0, 0.0), self::REFERENCE_HEIGHT_CM));
        $small = max(0.0, min(1.0, (self::REFERENCE_HEIGHT_CM - $height) / 35.0));
        $scale = min($this->fitScale($bounds), $referenceScale * (1.0 + 0.10 * $small));

        $originX = DessinCommun::WIDTH * DessinCommun::SCALE / 2 - $scale * ($bounds[0] + $bounds[1]) / 2;
        $originY = DessinCommun::HEIGHT * DessinCommun::SCALE * 0.52 - $scale * ($bounds[2] + $bounds[3]) / 2;

        return $make($height, $scale, $originX, $originY);
    }

    /**
     * @param array{float, float, float, float} $bounds [xMin, xMax, yMin, yMax] à l'échelle 1
     */
    private function fitScale(array $bounds): float
    {
        $width = max(1.0, $bounds[1] - $bounds[0]);
        $height = max(1.0, $bounds[3] - $bounds[2]);

        return min(
            0.90 * DessinCommun::WIDTH * DessinCommun::SCALE / $width,
            0.90 * DessinCommun::HEIGHT * DessinCommun::SCALE / $height,
        );
    }

    /**
     * Boîte englobante à l'écran (échelle 1) des points extrêmes du piano, ombre au sol comprise.
     *
     * @return array{float, float, float, float}
     */
    private function bounds(PianoCamera $camera, float $height): array
    {
        $xs = [];
        $ys = [];
        foreach ([-8.0, self::WIDTH_CM + 8.0] as $x) {
            foreach ([-self::KEYBED_CM - 8.0, self::DEPTH_CM + 4.0] as $y) {
                foreach ([0.0, $height] as $z) {
                    [$px, $py] = $camera->project($x, $y, $z);
                    $xs[] = $px;
                    $ys[] = $py;
                }
            }
        }

        return [min($xs), max($xs), min($ys), max($ys)];
    }

    // ------------------------------------------------------------------------------------------
    // Ombre au sol
    // ------------------------------------------------------------------------------------------

    /**
     * Ombre douce : l'emprise de la caisse et du clavier, agrandie en couches de plus en plus transparentes.
     */
    private function drawFloorShadow(PianoCanvas $canvas): void
    {
        for ($i = 0; $i < 14; ++$i) {
            $m = 11.0 - 0.7 * $i;
            $canvas->polygon([
                [-$m, -self::KEYBED_CM - $m + 2, 0.0],
                [self::WIDTH_CM + $m, -self::KEYBED_CM - $m + 2, 0.0],
                [self::WIDTH_CM + $m, self::DEPTH_CM + $m, 0.0],
                [-$m, self::DEPTH_CM + $m, 0.0],
            ], [0, 0, 0], 122);
        }
    }

    // ------------------------------------------------------------------------------------------
    // Caisse
    // ------------------------------------------------------------------------------------------

    /**
     * Flanc côté des graves (loin) : on voit sa tranche avant et sa face intérieure.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawLeftSide(PianoCanvas $canvas, array $colors, float $height): void
    {
        $canvas->box(0.0, 0.0, 0.0, self::SIDE_CM, self::DEPTH_CM, $height, static fn (string $f): array => DessinCommun::lacquer(
            $colors,
            'x' === $f ? 1.0 : 0.0,
            'y' === $f ? -1.0 : 0.2,
            'z' === $f ? 1.0 : 0.5,
        ), DessinCommun::mix($colors[1], [255, 250, 240], 0.5));
    }

    /**
     * Flanc côté des aigus (proche) : face extérieure modelée, du devant (éclairé) vers le fond.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawRightSide(PianoCanvas $canvas, array $colors, float $height): void
    {
        $x1 = self::WIDTH_CM;
        $canvas->box($x1 - self::SIDE_CM, 0.0, 0.0, $x1, self::DEPTH_CM, $height, static fn (string $f): array => DessinCommun::lacquer($colors, 0.0, -1.0, 0.5), DessinCommun::mix($colors[1], [255, 250, 240], 0.5));
        $this->faceX($canvas, $colors, $x1, 0.0, self::DEPTH_CM, 0.0, $height);
        $edge = DessinCommun::mix($colors[1], [255, 250, 240], 0.45);
        $canvas->line([$x1, 0.3, 0.0], [$x1, 0.3, $height], $edge, 0.9);
    }

    /**
     * Face avant : panneau supérieur (sous le couvercle, derrière le pupitre), cadre et panneau inférieur
     * en retrait, ombre du clavier ouvert.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawFront(PianoCanvas $canvas, array $colors, float $height): void
    {
        $x0 = self::SIDE_CM;
        $x1 = self::WIDTH_CM - self::SIDE_CM;
        $top = $height - self::LID_CM;

        // Cadre du bas jusqu'au sol, puis panneau supérieur jusqu'au couvercle.
        $this->faceY($canvas, $colors, $x0, $x1, 0.0, 0.0, 62.0);
        $this->faceY($canvas, $colors, $x0, $x1, 0.0, 62.0, $top);

        // Panneau inférieur en retrait : même laque, plus sombre, filets clair en haut et à droite.
        $this->faceY($canvas, $colors, 16.0, $x1 - 10.0, 2.5, 10.0, 56.0, 0.62);
        $edge = DessinCommun::mix($colors[1], [255, 250, 240], 0.5);
        $canvas->line([16.0, 2.5, 56.0], [$x1 - 10.0, 2.5, 56.0], $edge, 1.0);
        $canvas->line([$x1 - 10.0, 2.5, 56.0], [$x1 - 10.0, 2.5, 10.0], $edge, 0.8);
        $canvas->line([16.0, 2.5, 56.0], [16.0, 2.5, 10.0], DessinCommun::scaleColor($colors[0], 0.45), 1.0);

        // Plinthe, juste sous le panneau inférieur.
        $this->faceY($canvas, $colors, $x0, $x1, 0.5, 0.0, 7.0, 0.55);

        // Ombre derrière le clavier ouvert (le cylindre est relevé) : bande sombre au-dessus des touches,
        // dégradée vers le haut, et liseré clair à l'arête du panneau supérieur.
        $base = $this->deskBase($height);
        $a = self::KEYS_MARGIN_CM;
        $b = self::WIDTH_CM - self::KEYS_MARGIN_CM;
        $steps = 6;
        for ($k = 0; $k < $steps; ++$k) {
            $za = DessinCommun::Z_KEYS + ($base - DessinCommun::Z_KEYS) * $k / $steps;
            $zb = DessinCommun::Z_KEYS + ($base - DessinCommun::Z_KEYS) * ($k + 1) / $steps;
            $canvas->polygon([[$a, 0.2, $za], [$b, 0.2, $za], [$b, 0.2, $zb], [$a, 0.2, $zb]], DessinCommun::mix([8, 6, 7], [30, 26, 27], $k / ($steps - 1)));
        }
        $canvas->line([$a, 0.2, $base], [$b, 0.2, $base], DessinCommun::mix($colors[1], [255, 250, 240], 0.5), 1.0);
    }

    /**
     * Face verticale à x constant (côté aigus) : dégradé du devant éclairé vers le fond, reflet de laque.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function faceX(PianoCanvas $canvas, array $colors, float $x, float $y0, float $y1, float $z0, float $z1): void
    {
        $bands = 40;
        $strips = 90;
        for ($i = 0; $i < $bands; ++$i) {
            $v = ($i + 0.5) / $bands;
            $ya = $y0 + ($y1 - $y0) * $i / $bands;
            $yb = $y0 + ($y1 - $y0) * ($i + 1) / $bands;
            for ($k = 0; $k < $strips; ++$k) {
                $h = ($k + 0.5) / $strips;
                $za = $z0 + ($z1 - $z0) * $k / $strips;
                $zb = $z0 + ($z1 - $z0) * ($k + 1) / $strips;
                $canvas->polygon([[$x, $ya, $za], [$x, $yb, $za], [$x, $yb, $zb], [$x, $ya, $zb]], DessinCommun::lacquer($colors, 0.55, -0.55 + 0.7 * $v, $h));
            }
        }
    }

    /**
     * Face de face (plan y constant) en bandes verticales : dégradé continu de gauche à droite, reflet de
     * laque doux de la fonction commune.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function faceY(PianoCanvas $canvas, array $colors, float $x0, float $x1, float $y, float $z0, float $z1, float $shade = 1.0): void
    {
        if ($z1 - $z0 < 0.1) {
            return;
        }
        $bands = 120;
        $strips = 80;
        for ($i = 0; $i < $bands; ++$i) {
            $u = ($i + 0.5) / $bands;
            $xa = $x0 + ($x1 - $x0) * $i / $bands;
            $xb = $x0 + ($x1 - $x0) * ($i + 1) / $bands;
            for ($k = 0; $k < $strips; ++$k) {
                $h = ($k + 0.5) / $strips;
                $za = $z0 + ($z1 - $z0) * $k / $strips;
                $zb = $z0 + ($z1 - $z0) * ($k + 1) / $strips;
                $rgb = DessinCommun::lacquer($colors, -0.5 + 1.1 * $u, -0.5, $h);
                $rgb = DessinCommun::mix($rgb, [255, 250, 242], 0.14 * exp(-((($u - 0.62) / 0.16) ** 2)));
                if ($shade < 1.0) {
                    $rgb = DessinCommun::scaleColor($rgb, $shade);
                }
                $canvas->polygon([[$xa, $y, $za], [$xb, $y, $za], [$xb, $y, $zb], [$xa, $y, $zb]], $rgb);
            }
        }
    }

    /**
     * Face horizontale : dégradé du devant (éclairé) vers le fond.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function faceTop(PianoCanvas $canvas, array $colors, float $x0, float $x1, float $y0, float $y1, float $z): void
    {
        $strips = 36;
        for ($k = 0; $k < $strips; ++$k) {
            $v = ($k + 0.5) / $strips;
            $ya = $y0 + ($y1 - $y0) * $k / $strips;
            $yb = $y0 + ($y1 - $y0) * ($k + 1) / $strips;
            $canvas->polygon([[$x0, $ya, $z], [$x1, $ya, $z], [$x1, $yb, $z], [$x0, $yb, $z]], DessinCommun::lacquer($colors, 0.3, -0.35 + 0.6 * $v, 0.55));
        }
    }

    // ------------------------------------------------------------------------------------------
    // Joues du clavier, pédales et appuis
    // ------------------------------------------------------------------------------------------

    /**
     * Joues (bras) du clavier : plaques minces dont le devant est arrondi en quart de cercle.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawCheeks(PianoCanvas $canvas, array $colors): void
    {
        $xs = self::WIDTH_CM - self::CHEEK_CM;
        // Fente sombre entre chaque joue et les touches.
        foreach ([[self::CHEEK_CM, self::KEYS_MARGIN_CM], [self::WIDTH_CM - self::KEYS_MARGIN_CM, $xs]] as [$a, $b]) {
            $canvas->polygon([[$a, -self::KEYBED_CM + 1.0, DessinCommun::Z_KEYS + 0.05], [$b, -self::KEYBED_CM + 1.0, DessinCommun::Z_KEYS + 0.05], [$b, -0.6, DessinCommun::Z_KEYS + 0.05], [$a, -0.6, DessinCommun::Z_KEYS + 0.05]], [10, 8, 9]);
        }

        $this->drawCheek($canvas, $colors, 0.0, self::CHEEK_CM);
        $this->drawCheek($canvas, $colors, $xs, self::WIDTH_CM);
    }

    /**
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawCheek(PianoCanvas $canvas, array $colors, float $x0, float $x1): void
    {
        $zb = DessinCommun::Z_KEYBED;
        $zt = self::Z_CHEEK_TOP;
        $r = 9.0;
        $d = self::KEYBED_CM;
        $ym = -0.6;

        // Profil (y, z), de l'arrière haut au devant bas : dessus plat, quart de cercle, devant droit.
        $profile = [[$ym, $zt], [-$d + $r, $zt]];
        $normals = [-0.15];
        $steps = 8;
        for ($i = 1; $i <= $steps; ++$i) {
            $a = \M_PI / 2 + \M_PI / 2 * $i / $steps;
            $profile[] = [-$d + $r + $r * cos($a), $zt - $r + $r * sin($a)];
            $normals[] = cos($a - \M_PI / 4 / $steps);
        }
        $profile[] = [-$d, $zb];
        $normals[] = -1.0;

        $edge = DessinCommun::mix($colors[1], [255, 250, 240], 0.55);
        for ($i = 0, $n = \count($profile) - 1; $i < $n; ++$i) {
            [$ya, $za] = $profile[$i];
            [$yb, $zb2] = $profile[$i + 1];
            $canvas->polygon([[$x0, $ya, $za], [$x1, $ya, $za], [$x1, $yb, $zb2], [$x0, $yb, $zb2]], DessinCommun::lacquer($colors, 0.2, max(-1.0, min(1.0, $normals[$i])), 0.7));
        }

        // Face extérieure : remplissage puis dégradé vertical par tranches.
        $outer = array_map(static fn (array $p): array => [$x1, $p[0], $p[1]], array_merge($profile, [[$ym, $zb]]));
        $canvas->polygon($outer, DessinCommun::lacquer($colors, 1.0, 0.1, 0.45));
        $slices = 40;
        for ($k = 0; $k < $slices; ++$k) {
            $h = ($k + 0.5) / $slices;
            $za = $zb + ($zt - $zb) * $k / $slices;
            $zc = $zb + ($zt - $zb) * ($k + 1) / $slices;
            $piece = $this->clipProfile($profile, $ym, $za, $zc);
            if (\count($piece) >= 3) {
                $canvas->polygon(array_map(static fn (array $p): array => [$x1, $p[0], $p[1]], $piece), DessinCommun::lacquer($colors, 1.0, 0.1, $h));
            }
        }
        // Arête claire le long du devant arrondi.
        for ($i = 0, $n = \count($profile) - 1; $i < $n; ++$i) {
            $canvas->line([$x1, $profile[$i][0], $profile[$i][1]], [$x1, $profile[$i + 1][0], $profile[$i + 1][1]], $edge, 0.9);
        }
    }

    /**
     * Tranche horizontale z0..z1 de la plaque de joue (profil rendu convexe, fermé par le fond y = $ym).
     *
     * @param list<array{float, float}> $profile
     *
     * @return list<array{float, float}>
     */
    private function clipProfile(array $profile, float $ym, float $z0, float $z1): array
    {
        $zMin = DessinCommun::Z_KEYBED;
        $polygon = array_merge($profile, [[$ym, $zMin]]);
        $out = [];
        foreach ([[$z0, true], [$z1, false]] as [$value, $above]) {
            $out = [];
            $n = \count($polygon);
            for ($i = 0; $i < $n; ++$i) {
                $cur = $polygon[$i];
                $prev = $polygon[($i + $n - 1) % $n];
                $curIn = $above ? $cur[1] >= $value : $cur[1] <= $value;
                $prevIn = $above ? $prev[1] >= $value : $prev[1] <= $value;
                if ($curIn !== $prevIn) {
                    $t = ($value - $prev[1]) / ($cur[1] - $prev[1]);
                    $out[] = [$prev[0] + $t * ($cur[0] - $prev[0]), $value];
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

        return $out;
    }

    /**
     * Trois pédales de laiton sur une plinthe, centrées sous le clavier.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawPedals(PianoCanvas $canvas, array $colors): void
    {
        $canvas->box(50.0, -4.0, 3.0, 100.0, 0.0, 9.0, static fn (string $f): array => DessinCommun::lacquer(
            $colors,
            'x' === $f ? 1.0 : 0.0,
            'y' === $f ? -1.0 : 0.0,
            'z' === $f ? 1.0 : 0.4,
        ), [226, 190, 110]);
        foreach ([62.0, 75.0, 88.0] as $cx) {
            $canvas->box($cx - 3.4, -11.0, 4.5, $cx + 3.4, -3.0, 7.2, static fn (string $f): array => match ($f) {
                'z' => [236, 202, 118],
                'y' => [140, 104, 44],
                default => [176, 138, 62],
            }, [255, 236, 170]);
        }
    }

    /**
     * Sous 112 cm : deux pieds galbés sous les joues du clavier. À partir de 112 cm : deux consoles verticales
     * posées sur des sabots.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawSupports(PianoCanvas $canvas, array $colors, float $height): void
    {
        $surface = static fn (float $nx, float $ny, float $h): array => DessinCommun::lacquer($colors, $nx, $ny, $h);
        $brass = static fn (float $nx, float $ny, float $h): array => [
            (int) (150 + 80 * max(0.0, $nx * 0.5 - $ny * 0.6) + 20 * $h),
            (int) (112 + 70 * max(0.0, $nx * 0.5 - $ny * 0.6) + 20 * $h),
            (int) (48 + 50 * max(0.0, $nx * 0.5 - $ny * 0.6)),
        ];

        foreach ([4.0, self::WIDTH_CM - 4.0] as $cx) {
            if ($height < self::CONSOLE_BELOW_CM) {
                $canvas->prism($cx, -13.0, 5.0, DessinCommun::Z_KEYBED + 1, 3.0 * \M_SQRT2, 5.2 * \M_SQRT2, 4, 45.0, $surface, 60);
                $canvas->prism($cx, -13.0, 0.0, 5.0, 3.0, 3.6, 10, 0.0, $brass, 3);
                continue;
            }
            $face = static fn (string $f): array => $surface('x' === $f ? 1.0 : 0.0, 'y' === $f ? -1.0 : 0.2, 'z' === $f ? 1.0 : 0.5);
            $canvas->box($cx - 3.0, -19.0, 4.0, $cx + 3.0, -13.0, DessinCommun::Z_KEYBED + 1, $face, DessinCommun::mix($colors[1], [255, 250, 240], 0.5));
            $canvas->box($cx - 5.5, -24.0, 0.0, $cx + 5.5, -8.0, 4.0, $face, DessinCommun::mix($colors[1], [255, 250, 240], 0.5));
        }
    }

    // ------------------------------------------------------------------------------------------
    // Pupitre et couvercle
    // ------------------------------------------------------------------------------------------

    /** Hauteur de la tablette du pupitre : le plus haut possible sous le couvercle. */
    private function deskBase(float $height): float
    {
        return min(84.0, $height - self::LID_CM - 18.0);
    }

    /**
     * Pupitre : planche inclinée vers l'arrière, modelée, avec une tablette à son pied.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawMusicDesk(PianoCanvas $canvas, array $colors, float $height): void
    {
        $x0 = 30.0;
        $x1 = self::WIDTH_CM - 30.0;
        $z = $this->deskBase($height);
        $strips = 40;
        $bands = 36;
        for ($i = 0; $i < $bands; ++$i) {
            $u = ($i + 0.5) / $bands;
            $xa = $x0 + ($x1 - $x0) * $i / $bands;
            $xb = $x0 + ($x1 - $x0) * ($i + 1) / $bands;
            for ($k = 0; $k < $strips; ++$k) {
                $t0 = $k / $strips;
                $t1 = ($k + 1) / $strips;
                $rgb = DessinCommun::scaleColor(DessinCommun::lacquer($colors, -0.4 + 1.0 * $u, -0.35, 0.3 + 0.4 * ($k + 0.5) / $strips), 0.82);
                $canvas->polygon([[$xa, 3.0 + 8.0 * $t0, $z + 16 * $t0], [$xb, 3.0 + 8.0 * $t0, $z + 16 * $t0], [$xb, 3.0 + 8.0 * $t1, $z + 16 * $t1], [$xa, 3.0 + 8.0 * $t1, $z + 16 * $t1]], $rgb);
            }
        }
        $canvas->line([$x0, 11.0, $z + 16], [$x1, 11.0, $z + 16], DessinCommun::mix($colors[1], [255, 250, 240], 0.6), 1.4);
        $canvas->box($x0 - 1.5, 0.5, $z - 1.0, $x1 + 1.5, 5.0, $z + 1.6, static fn (string $f): array => DessinCommun::lacquer($colors, 0.3, -0.9, 'z' === $f ? 1.0 : 0.5), DessinCommun::mix($colors[1], [255, 250, 240], 0.6));
    }

    /**
     * Couvercle supérieur fermé : plateau en légère saillie sur une moulure, séparés d'un joint sombre.
     * Dégradé continu, arêtes éclaircies.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    private function drawLid(PianoCanvas $canvas, array $colors, float $height): void
    {
        $edge = DessinCommun::mix($colors[1], [255, 250, 240], 0.55);
        $joint = DessinCommun::scaleColor($colors[0], 0.3);
        $zMold = $height - self::LID_CM;
        $zSlab = $height - 1.8;

        // Moulure (en retrait), puis plateau.
        $this->faceX($canvas, $colors, self::WIDTH_CM + 1.2, -1.6, self::DEPTH_CM + 1.6, $zMold, $zSlab);
        $this->faceY($canvas, $colors, -1.2, self::WIDTH_CM + 1.2, -1.6, $zMold, $zSlab, 0.8);
        $this->faceX($canvas, $colors, self::WIDTH_CM + 2.5, -3.0, self::DEPTH_CM + 3.0, $zSlab, $height);
        $this->faceY($canvas, $colors, -2.5, self::WIDTH_CM + 2.5, -3.0, $zSlab, $height);
        $this->faceTop($canvas, $colors, -2.5, self::WIDTH_CM + 2.5, -3.0, self::DEPTH_CM + 3.0, $height);

        // Joint sombre sous le plateau, arêtes claires.
        $canvas->line([-2.5, -3.0, $zSlab], [self::WIDTH_CM + 2.5, -3.0, $zSlab], $joint, 0.9);
        $canvas->line([self::WIDTH_CM + 2.5, -3.0, $zSlab], [self::WIDTH_CM + 2.5, self::DEPTH_CM + 3.0, $zSlab], $joint, 0.9);
        $canvas->line([-2.5, -3.0, $height], [self::WIDTH_CM + 2.5, -3.0, $height], $edge, 1.2);
        $canvas->line([self::WIDTH_CM + 2.5, -3.0, $height], [self::WIDTH_CM + 2.5, self::DEPTH_CM + 3.0, $height], $edge, 1.2);
    }
}
