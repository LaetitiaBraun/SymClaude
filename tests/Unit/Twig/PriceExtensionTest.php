<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\PriceExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Translator;

#[CoversClass(PriceExtension::class)]
final class PriceExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function montantsProvider(): iterable
    {
        yield 'zéro' => [0, "0,00\u{00A0}€"];
        yield 'cinq centimes' => [5, "0,05\u{00A0}€"];
        yield 'moins de deux euros' => [199, "1,99\u{00A0}€"];
        yield 'milliers' => [1_650_000, "16\u{202F}500,00\u{00A0}€"];
        yield 'prix maximal du catalogue' => [18_000_000, "180\u{202F}000,00\u{00A0}€"];
        yield 'montant négatif' => [-1999, "-19,99\u{00A0}€"];
        yield 'négatif avec milliers' => [-1_650_005, "-16\u{202F}500,05\u{00A0}€"];
    }

    #[Test]
    #[DataProvider('montantsProvider')]
    public function formatPriceFormateLesCentimesAuFormatFrancais(int $centimes, string $attendu): void
    {
        $resultat = self::extension('fr')->formatPrice($centimes);

        self::assertSame($attendu, $resultat, \sprintf('Le montant %d centimes doit être formaté exactement.', $centimes));
    }

    #[Test]
    public function formatPriceUtiliseLesBonnesEspacesInsecables(): void
    {
        $resultat = self::extension('fr')->formatPrice(1_650_000);

        self::assertStringContainsString("\u{202F}", $resultat, 'Les milliers sont séparés par une espace fine insécable (U+202F).');
        self::assertStringContainsString("\u{00A0}€", $resultat, 'Une espace insécable (U+00A0) précède le symbole €.');
        self::assertStringNotContainsString(' ', $resultat, 'Aucune espace ordinaire ne doit subsister.');
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function montantsParLangueProvider(): iterable
    {
        foreach (['en', 'ja'] as $langue) {
            yield $langue.' : zéro' => [$langue, 0, '€0.00'];
            yield $langue.' : cinq centimes' => [$langue, 5, '€0.05'];
            yield $langue.' : milliers' => [$langue, 1_650_000, '€16,500.00'];
            yield $langue.' : prix maximal' => [$langue, 18_000_000, '€180,000.00'];
            yield $langue.' : négatif' => [$langue, -1999, '-€19.99'];
        }
    }

    #[Test]
    #[DataProvider('montantsParLangueProvider')]
    public function formatPriceFormateEnEurosAuFormatDeChaqueLangue(string $langue, int $centimes, string $attendu): void
    {
        self::assertSame($attendu, self::extension($langue)->formatPrice($centimes));
    }

    private static function extension(string $langue): PriceExtension
    {
        return new PriceExtension(new Translator($langue));
    }
}
