<?php

declare(strict_types=1);

namespace App\Demo;

use Vich\UploaderBundle\FileAbstraction\ReplacingFile;

/**
 * Éléments de dessin communs aux pianos à queue et aux pianos droits : constantes de l'image,
 * lumière, couleurs de finition, laque, fond de scène, clavier et écriture du JPEG.
 */
final class DessinCommun
{
    public const WIDTH = 1200;
    public const HEIGHT = 900;
    /** Facteur de suréchantillonnage pour l'anticrénelage. */
    public const SCALE = 3;

    // Hauteurs en cm communes au clavier des deux formes.
    public const Z_KEYBED = 66.0;
    public const Z_KEYS = 74.0;

    /** Lumière principale (direction horizontale, vers la source) et reflet dominant de la laque. */
    public const LIGHT = [0.3, -0.95];
    public const GLINT = [0.9, -0.42];

    /**
     * Couleurs de caisse [ton moyen, ton éclairé] selon un mot-clé de la finition (premier trouvé).
     *
     * @var array<string, array{0: array{int, int, int}, 1: array{int, int, int}}>
     */
    public const FINISHES = [
        'noir' => [[26, 24, 25], [82, 80, 90]],
        'ébène' => [[26, 24, 25], [82, 80, 90]],
        'ebene' => [[26, 24, 25], [82, 80, 90]],
        'noyer' => [[104, 68, 42], [176, 128, 88]],
        'acajou' => [[124, 44, 30], [196, 98, 72]],
        'palissandre' => [[72, 36, 46], [136, 82, 98]],
        'blanc' => [[226, 222, 212], [255, 255, 252]],
    ];

    /**
     * @return array{0: array{int, int, int}, 1: array{int, int, int}}
     */
    public static function finishColors(string $finish): array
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
     * Fond de scène : mur sombre, sol plus clair, halo de projecteur. Calculé en petite taille puis agrandi
     * (le dégradé est lisse, inutile de le calculer pixel par pixel en pleine résolution).
     */
    public static function drawBackground(\GdImage $big, int $width, int $height): void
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
                    ? self::mix([9, 8, 13], [30, 26, 33], $v / $horizon)
                    : self::mix([30, 26, 30], [13, 11, 13], ($v - $horizon) / (1 - $horizon));
                // Raccord doux entre le mur et le sol.
                $base = self::mix($base, [24, 21, 25], max(0.0, 1 - abs($v - $horizon) / 0.08) * 0.5);

                // Halo du projecteur derrière le piano, puis flaque de lumière au sol.
                $halo = exp(-((($u - 0.5) ** 2) / 0.10 + (($v - 0.40) ** 2) / 0.12));
                $pool = exp(-((($u - 0.5) ** 2) / 0.16 + (($v - 0.78) ** 2) / 0.012));
                $vignette = 1.0 - 0.55 * ((($u - 0.5) * 1.5) ** 2 + (($v - 0.5) * 1.2) ** 2);

                $r = ($base[0] + 62 * $halo + 46 * $pool) * $vignette;
                $g = ($base[1] + 52 * $halo + 38 * $pool) * $vignette;
                $b = ($base[2] + 40 * $halo + 28 * $pool) * $vignette;
                imagesetpixel($small, $x, $y, self::pack($r, $g, $b));
            }
        }
        imagecopyresampled($big, $small, 0, 0, 0, 0, $width, $height, $w, $h);
    }

    /**
     * Couleur de laque : ton selon l'orientation de la face, bande de reflet (boîte à lumière) vers les
     * deux tiers de la hauteur, arête claire en haut, reflet du sol sombre en bas.
     *
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     *
     * @return array{int, int, int}
     */
    public static function lacquer(array $colors, float $nx, float $ny, float $h): array
    {
        $light = max(-1.0, min(1.0, $nx * self::LIGHT[0] + $ny * self::LIGHT[1]));
        $t = 0.5 + 0.5 * $light;
        $t = max(0.0, min(1.0, $t * (0.82 + 0.3 * $h) - 0.1 * (1 - $h) ** 2));

        $dark = self::scaleColor($colors[0], 0.45);
        $rgb = $t < 0.5
            ? self::mix($dark, $colors[0], $t * 2)
            : self::mix($colors[0], $colors[1], ($t - 0.5) * 2);

        $glint = max(0.0, $nx * self::GLINT[0] + $ny * self::GLINT[1]) ** 6;
        $band = exp(-((($h - 0.66) / 0.09) ** 2)) * (0.10 + 0.9 * $glint);
        $edge = max(0.0, ($h - 0.9) / 0.1) * 0.5;
        $rgb = self::mix($rgb, [255, 250, 242], min(0.95, $band * 0.8 + $edge));

        return self::mix($rgb, [0, 0, 0], max(0.0, 0.2 - $h) / 0.2 * 0.35);
    }

    /**
     * @return list<array{float, float, float}>
     */
    public static function circle(float $x, float $y, float $radius, float $z, int $steps): array
    {
        $points = [];
        for ($i = 0; $i < $steps; ++$i) {
            $a = 2 * \M_PI * $i / $steps;
            $points[] = [$x + $radius * cos($a), $y + $radius * sin($a), $z];
        }

        return $points;
    }

    /**
     * @param array{int, int, int} $a
     * @param array{int, int, int} $b
     *
     * @return array{int, int, int}
     */
    public static function mix(array $a, array $b, float $t): array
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
    public static function scaleColor(array $rgb, float $factor): array
    {
        return [
            (int) max(0, min(255, round($rgb[0] * $factor))),
            (int) max(0, min(255, round($rgb[1] * $factor))),
            (int) max(0, min(255, round($rgb[2] * $factor))),
        ];
    }

    public static function pack(float $r, float $g, float $b): int
    {
        return ((int) max(0, min(255, $r)) << 16) | ((int) max(0, min(255, $g)) << 8) | (int) max(0, min(255, $b));
    }

    /**
     * Clavier : caisse du clavier, joue gauche, 52 touches blanches et 36 noires groupées par 2 et 3,
     * feutre rouge, puis joue droite (plus proche de la caméra, elle recouvre le bout du clavier).
     *
     * @param float                                                   $w          largeur de la caisse (cm)
     * @param float                                                   $depth      profondeur du clavier devant la caisse (cm)
     * @param float                                                   $cheekTop   hauteur du haut des joues du clavier (cm)
     * @param float                                                   $cheek      largeur réservée aux joues de chaque côté (cm)
     * @param bool                                                    $pianoDroit si vrai : joues non dessinées (le piano droit a les siennes) et touches blanches plus ivoire
     * @param array{0: array{int, int, int}, 1: array{int, int, int}} $colors
     */
    public static function drawKeyboard(PianoCanvas $canvas, array $colors, float $w, float $depth, float $cheekTop, float $cheek = 13.5, bool $pianoDroit = false): void
    {
        $face = static fn (float $light, float $h = 0.5): \Closure => static fn (string $f): array => self::lacquer(
            $colors,
            'x' === $f ? 1.0 : 0.0,
            'y' === $f ? -1.0 : ('z' === $f ? 0.0 : 0.3),
            'z' === $f ? 1.0 : $h,
        );

        // Caisse du clavier et joue gauche.
        $canvas->box(0.0, -$depth, self::Z_KEYBED, $w, 0.0, self::Z_KEYS, $face(0.5, 0.4), self::mix($colors[1], [255, 250, 240], 0.5));
        if (!$pianoDroit) {
            $canvas->box(0.0, -$depth, self::Z_KEYBED, $cheek, -0.5, $cheekTop, $face(0.5, 0.6), self::mix($colors[1], [255, 250, 240], 0.5));
        }

        // Feutre rouge au pied de la planche de façade.
        $canvas->box($cheek, -2.6, self::Z_KEYS, $w - $cheek, -0.3, self::Z_KEYS + 3.4, static fn (string $f): array => 'z' === $f ? [176, 30, 46] : [124, 18, 32]);

        $keysLeft = $cheek;
        $keysRight = $w - $cheek;
        $keyWidth = ($keysRight - $keysLeft) / 52;
        $front = -$depth + 1.5;
        $back = -3.4;

        // Touches blanches : un bloc d'ivoire, séparé par de fins traits.
        $canvas->box($keysLeft, $front, self::Z_KEYS - 2.0, $keysRight, $back, self::Z_KEYS + 1.4, static fn (string $f): array => match ($f) {
            'z' => $pianoDroit ? [242, 232, 204] : [250, 246, 234],
            'y' => $pianoDroit ? [212, 198, 168] : [222, 216, 202],
            default => $pianoDroit ? [186, 172, 142] : [200, 194, 180],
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
        if (!$pianoDroit) {
            $canvas->box($w - $cheek, -$depth, self::Z_KEYBED, $w, -0.5, $cheekTop, $face(0.5, 0.6), self::mix($colors[1], [255, 250, 240], 0.5));
        }
    }

    /**
     * Crée le canevas suréchantillonné.
     */
    public static function createBigImage(): \GdImage
    {
        $big = imagecreatetruecolor(self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE);
        if (false === $big) {
            throw new \RuntimeException('GD : impossible de créer l\'image.');
        }
        imagealphablending($big, true);

        return $big;
    }

    /**
     * Réduit le canevas suréchantillonné (anticrénelage) et l'écrit en JPEG temporaire.
     */
    public static function encode(\GdImage $big): ReplacingFile
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if (false === $image) {
            throw new \RuntimeException('GD : impossible de créer l\'image.');
        }
        imagecopyresampled($image, $big, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE);

        $path = sys_get_temp_dir().'/piano_'.bin2hex(random_bytes(6)).'.jpg';
        if (!imagejpeg($image, $path, 88)) {
            throw new \RuntimeException(\sprintf('GD : écriture impossible dans « %s ».', $path));
        }

        return new ReplacingFile($path, true, true, true);
    }
}
