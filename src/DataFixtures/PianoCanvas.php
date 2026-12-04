<?php

declare(strict_types=1);

namespace App\DataFixtures;

/**
 * Surface de dessin GD en 3D pour les images de démo : projette des polygones, segments, boîtes
 * et prismes du monde (cm) à travers une {@see PianoCamera}. Les épaisseurs de trait sont données
 * en pixels de l'image finale ; `$unit` est le facteur de suréchantillonnage du canevas.
 */
final readonly class PianoCanvas
{
    public function __construct(
        public \GdImage $image,
        private PianoCamera $camera,
        private int $unit,
    ) {
    }

    /**
     * @param array{int, int, int} $rgb
     */
    public function color(array $rgb, int $alpha = 0): int
    {
        return (int) imagecolorallocatealpha($this->image, $rgb[0], $rgb[1], $rgb[2], $alpha);
    }

    /**
     * Polygone plein dont les sommets sont des points du monde [x, y, z].
     *
     * @param list<array{float, float, float}> $points
     * @param array{int, int, int}             $rgb
     */
    public function polygon(array $points, array $rgb, int $alpha = 0): void
    {
        if (\count($points) < 3) {
            return;
        }
        $flat = [];
        foreach ($points as [$x, $y, $z]) {
            [$px, $py] = $this->camera->project($x, $y, $z);
            $flat[] = (int) round($px);
            $flat[] = (int) round($py);
        }
        imagefilledpolygon($this->image, $flat, $this->color($rgb, $alpha));
    }

    /**
     * @param array{float, float, float} $a
     * @param array{float, float, float} $b
     * @param array{int, int, int}       $rgb
     */
    public function line(array $a, array $b, array $rgb, float $thickness = 1.0): void
    {
        [$ax, $ay] = $this->camera->project(...$a);
        [$bx, $by] = $this->camera->project(...$b);
        imagesetthickness($this->image, max(1, (int) round($thickness * $this->unit)));
        imageline($this->image, (int) round($ax), (int) round($ay), (int) round($bx), (int) round($by), $this->color($rgb));
        imagesetthickness($this->image, 1);
    }

    /**
     * Contour d'un polygone du monde.
     *
     * @param list<array{float, float, float}> $points
     * @param array{int, int, int}             $rgb
     */
    public function outline(array $points, array $rgb, float $thickness = 1.0): void
    {
        for ($i = 0, $n = \count($points); $i < $n; ++$i) {
            $this->line($points[$i], $points[($i + 1) % $n], $rgb, $thickness);
        }
    }

    /**
     * Boîte alignée sur les axes. Seules les trois faces visibles de la caméra sont dessinées :
     * « x » (face côté aigus), « y » (face avant, côté clavier) et « z » (dessus).
     *
     * @param \Closure(string): array{int, int, int} $faceColor couleur selon la face
     * @param array{int, int, int}|null              $edge      liseré clair sur le dessus (arête éclairée)
     */
    public function box(
        float $x0,
        float $y0,
        float $z0,
        float $x1,
        float $y1,
        float $z1,
        \Closure $faceColor,
        ?array $edge = null,
    ): void {
        $this->polygon([[$x1, $y0, $z0], [$x1, $y1, $z0], [$x1, $y1, $z1], [$x1, $y0, $z1]], $faceColor('x'));
        $this->polygon([[$x0, $y0, $z0], [$x1, $y0, $z0], [$x1, $y0, $z1], [$x0, $y0, $z1]], $faceColor('y'));
        $top = [[$x0, $y0, $z1], [$x1, $y0, $z1], [$x1, $y1, $z1], [$x0, $y1, $z1]];
        $this->polygon($top, $faceColor('z'));
        if (null !== $edge) {
            $this->line($top[0], $top[1], $edge, 1.0);
            $this->line($top[1], $top[2], $edge, 1.0);
        }
    }

    /**
     * Prisme (ou tronc) à base régulière, pour les pieds et les poteaux : les faces tournées vers la
     * caméra sont tracées en bandes verticales pour le dégradé de laque.
     *
     * @param \Closure(float, float, float): array{int, int, int} $surface couleur selon la normale horizontale de la face (nx, ny) et la hauteur (0 à 1)
     */
    public function prism(
        float $cx,
        float $cy,
        float $z0,
        float $z1,
        float $radiusBottom,
        float $radiusTop,
        int $sides,
        float $rotationDeg,
        \Closure $surface,
        int $strips = 4,
    ): void {
        [$vx, $vy] = $this->camera->towardViewer();
        $faces = [];
        for ($i = 0; $i < $sides; ++$i) {
            $a0 = deg2rad($rotationDeg + 360.0 * $i / $sides);
            $a1 = deg2rad($rotationDeg + 360.0 * ($i + 1) / $sides);
            $mid = ($a0 + $a1) / 2;
            $facing = cos($mid) * $vx + sin($mid) * $vy;
            if ($facing > 0.0) {
                $faces[] = [$facing, $a0, $a1, $mid];
            }
        }
        usort($faces, static fn (array $f, array $g): int => $f[0] <=> $g[0]);

        foreach ($faces as [, $a0, $a1, $mid]) {
            for ($s = 0; $s < $strips; ++$s) {
                $h0 = $s / $strips;
                $h1 = ($s + 1) / $strips;
                $r0 = $radiusBottom + ($radiusTop - $radiusBottom) * $h0;
                $r1 = $radiusBottom + ($radiusTop - $radiusBottom) * $h1;
                $za = $z0 + ($z1 - $z0) * $h0;
                $zb = $z0 + ($z1 - $z0) * $h1;
                $this->polygon([
                    [$cx + $r0 * cos($a0), $cy + $r0 * sin($a0), $za],
                    [$cx + $r0 * cos($a1), $cy + $r0 * sin($a1), $za],
                    [$cx + $r1 * cos($a1), $cy + $r1 * sin($a1), $zb],
                    [$cx + $r1 * cos($a0), $cy + $r1 * sin($a0), $zb],
                ], $surface(cos($mid), sin($mid), ($h0 + $h1) / 2));
            }
        }
    }
}
