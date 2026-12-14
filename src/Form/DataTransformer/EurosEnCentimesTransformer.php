<?php

declare(strict_types=1);

namespace App\Form\DataTransformer;

use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * Euros saisis (texte) <-> centimes (int), en arithmétique entière stricte : aucun float (ADR 0007, § 4).
 *
 * @implements DataTransformerInterface<mixed, mixed>
 */
final class EurosEnCentimesTransformer implements DataTransformerInterface
{
    public const MAXIMUM_EN_CENTIMES = 999_999_999;

    private const MESSAGE = 'Saisissez un prix en euros, par exemple 16500 ou 16500,50.';

    /**
     * Centimes -> « 16500,50 » (sans séparateur de milliers).
     */
    public function transform(mixed $value): string
    {
        if (null === $value || '' === $value) {
            return '';
        }
        if (!\is_int($value)) {
            throw new TransformationFailedException('Un montant en centimes entier est attendu.');
        }

        return \sprintf('%d,%02d', intdiv($value, 100), $value % 100);
    }

    /**
     * Texte saisi -> centimes.
     */
    public function reverseTransform(mixed $value): int
    {
        if (null === $value || '' === $value) {
            throw new TransformationFailedException('Prix requis.', 0, null, 'Le prix est obligatoire : '.lcfirst(self::MESSAGE));
        }
        if (!\is_string($value)) {
            throw new TransformationFailedException(self::MESSAGE);
        }

        // Espaces ordinaires, insécables (U+00A0) et fins insécables (U+202F) retirés.
        $texte = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value);
        if (null === $texte || 1 !== preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?\z/', $texte, $m)) {
            throw new TransformationFailedException(self::MESSAGE, 0, null, self::MESSAGE);
        }

        $centimes = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
        if ($centimes > self::MAXIMUM_EN_CENTIMES) {
            throw new TransformationFailedException(self::MESSAGE, 0, null, self::MESSAGE);
        }

        return $centimes;
    }
}
