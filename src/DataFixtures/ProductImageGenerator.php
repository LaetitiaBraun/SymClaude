<?php

declare(strict_types=1);

namespace App\DataFixtures;

use Vich\UploaderBundle\FileAbstraction\ReplacingFile;

/**
 * Aide DEV / TEST uniquement : génère avec GD une image JPEG de démo pour un produit.
 *
 * Le fichier est créé dans le répertoire temporaire du système ; c'est Vich
 * (via `Product::setImageFile()`) qui le copie ensuite dans `public/uploads/products/`
 * sous un nom unique. Aucun téléchargement depuis Internet.
 *
 * Vich n'accepte qu'un `UploadedFile` ou un `ReplacingFile` : un `File` simple est ignoré
 * sans erreur. `ReplacingFile` (avec suppression du temporaire après copie) est le moyen
 * prévu hors requête HTTP.
 */
final class ProductImageGenerator
{
    private const WIDTH = 1200;
    private const HEIGHT = 900;
    /** Le texte est dessiné sur un petit canevas (police GD intégrée) puis agrandi. */
    private const SCALE = 4;

    /** Fonds sobres (R, G, B), choisis selon le nom pour rester déterministe. */
    private const BACKGROUNDS = [
        [38, 50, 72],
        [72, 44, 38],
        [44, 66, 56],
        [66, 48, 78],
        [90, 72, 40],
        [52, 52, 60],
    ];

    /**
     * @param string $title    Texte principal (nom du piano), découpé en lignes si besoin
     * @param string $subtitle Ligne secondaire (ex. : « Crapaud — 148 cm »)
     */
    public function generate(string $title, string $subtitle = ''): ReplacingFile
    {
        $smallWidth = intdiv(self::WIDTH, self::SCALE);
        $smallHeight = intdiv(self::HEIGHT, self::SCALE);

        $small = imagecreatetruecolor($smallWidth, $smallHeight);
        if (false === $small) {
            throw new \RuntimeException('GD : impossible de créer l\'image.');
        }

        [$r, $g, $b] = self::BACKGROUNDS[crc32($title) % \count(self::BACKGROUNDS)];
        imagefilledrectangle($small, 0, 0, $smallWidth, $smallHeight, (int) imagecolorallocate($small, $r, $g, $b));
        // Bandeau clair décoratif (évoque un clavier).
        imagefilledrectangle($small, 0, $smallHeight - 40, $smallWidth, $smallHeight, (int) imagecolorallocate($small, 240, 236, 228));
        $ink = (int) imagecolorallocate($small, 245, 245, 245);

        $y = 70;
        foreach (explode("\n", wordwrap($title, 28, "\n", true)) as $line) {
            $this->drawCentered($small, 5, $line, $y, $ink, $smallWidth);
            $y += 20;
        }
        if ('' !== $subtitle) {
            $this->drawCentered($small, 4, $this->ascii($subtitle), $y + 10, $ink, $smallWidth);
        }

        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if (false === $image) {
            throw new \RuntimeException('GD : impossible de créer l\'image.');
        }
        imagecopyresized($image, $small, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, $smallWidth, $smallHeight);

        $path = sys_get_temp_dir().'/piano_'.bin2hex(random_bytes(6)).'.jpg';
        if (!imagejpeg($image, $path, 85)) {
            throw new \RuntimeException(sprintf('GD : écriture impossible dans « %s ».', $path));
        }

        return new ReplacingFile($path, true, true, true);
    }

    private function drawCentered(\GdImage $image, int $font, string $text, int $y, int $color, int $width): void
    {
        $text = $this->ascii($text);
        $x = (int) max(0, ($width - imagefontwidth($font) * \strlen($text)) / 2);
        imagestring($image, $font, $x, $y, $text, $color);
    }

    /**
     * Les polices GD intégrées ne gèrent que le Latin-1 : on retire les accents.
     */
    private function ascii(string $text): string
    {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

        return false === $converted ? $text : preg_replace('/[^\x20-\x7E]/', '', $converted) ?? $converted;
    }
}
