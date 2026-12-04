<?php

declare(strict_types=1);

namespace App\DataFixtures;

/**
 * Caméra de la scène de démo : projection d'un point 3D (en cm) vers l'écran.
 *
 * Repère du monde : x vers le côté des aigus (droite du pianiste), y vers la queue (le clavier est à
 * y < 0), z vers le haut. La caméra regarde le piano du côté des aigus et un peu de face (azimut),
 * en plongée légère (inclinaison), avec une perspective faible.
 */
final readonly class PianoCamera
{
    private float $cosA;
    private float $sinA;
    private float $cosT;
    private float $sinT;
    private float $refRight;
    private float $refUp;
    private float $refDepth;

    /**
     * @param array{float, float, float} $reference point du monde qui sert de centre de perspective
     */
    public function __construct(
        private float $scale = 1.0,
        private float $originX = 0.0,
        private float $originY = 0.0,
        array $reference = [76.0, 120.0, 60.0],
        float $azimuthDeg = 38.0,
        float $tiltDeg = 31.0,
        private float $distance = 950.0,
    ) {
        $this->cosA = cos(deg2rad($azimuthDeg));
        $this->sinA = sin(deg2rad($azimuthDeg));
        $this->cosT = cos(deg2rad($tiltDeg));
        $this->sinT = sin(deg2rad($tiltDeg));
        [$right, $up, $depth] = $this->axes($reference[0], $reference[1], $reference[2]);
        $this->refRight = $right;
        $this->refUp = $up;
        $this->refDepth = $depth;
    }

    /**
     * @return array{float, float, float} [x écran, y écran, éloignement horizontal (grand = loin)]
     */
    public function project(float $x, float $y, float $z): array
    {
        [$right, $up, $depth, $forward] = $this->axes($x, $y, $z);
        $k = $this->distance / ($this->distance + $depth - $this->refDepth);

        return [
            $this->originX + $this->scale * $k * ($right - $this->refRight),
            $this->originY - $this->scale * $k * ($up - $this->refUp),
            $forward,
        ];
    }

    /**
     * Direction horizontale (dans le plan x, y) qui va de la scène vers la caméra.
     *
     * @return array{float, float}
     */
    public function towardViewer(): array
    {
        return [$this->cosA, -$this->sinA];
    }

    /**
     * @return array{float, float, float, float} [droite, haut, profondeur de vue, éloignement horizontal]
     */
    private function axes(float $x, float $y, float $z): array
    {
        $right = $x * $this->sinA + $y * $this->cosA;
        $forward = -$x * $this->cosA + $y * $this->sinA;

        return [
            $right,
            $z * $this->cosT + $forward * $this->sinT,
            $forward * $this->cosT - $z * $this->sinT,
            $forward,
        ];
    }
}
