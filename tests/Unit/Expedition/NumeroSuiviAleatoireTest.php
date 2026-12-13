<?php

declare(strict_types=1);

namespace App\Tests\Unit\Expedition;

use App\Expedition\NumeroSuiviAleatoire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(NumeroSuiviAleatoire::class)]
final class NumeroSuiviAleatoireTest extends TestCase
{
    private const FORMAT = '/^PN-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/';

    #[Test]
    public function leNumeroRespecteLeFormatPnXxxxXxxxXxxx(): void
    {
        $generateur = new NumeroSuiviAleatoire();

        for ($i = 0; $i < 200; ++$i) {
            self::assertMatchesRegularExpression(self::FORMAT, $generateur->generer(), 'Le format PN-XXXX-XXXX-XXXX est attendu.');
        }
    }

    #[Test]
    public function lAlphabetEstCeluiDeCrockfordSansILOU(): void
    {
        $attendu = array_values(array_diff(array_merge(range('0', '9'), range('A', 'Z')), ['I', 'L', 'O', 'U']));
        self::assertSame($attendu, str_split(NumeroSuiviAleatoire::ALPHABET), 'L\'alphabet doit être 0-9 et A-Z sans I, L, O, U (32 caractères).');
        foreach (['I', 'L', 'O', 'U'] as $interdit) {
            self::assertStringNotContainsString($interdit, NumeroSuiviAleatoire::ALPHABET, 'Le caractère '.$interdit.' est ambigu et doit être absent.');
        }
    }

    #[Test]
    public function deuxAppelsDonnentDesNumerosDifferents(): void
    {
        $generateur = new NumeroSuiviAleatoire();
        $numeros = [];
        for ($i = 0; $i < 50; ++$i) {
            $numeros[] = $generateur->generer();
        }

        self::assertCount(50, array_unique($numeros), 'Les numéros tirés doivent tous être différents.');
    }

    #[Test]
    public function depuisEntierEstDeterministe(): void
    {
        self::assertSame(NumeroSuiviAleatoire::depuisEntier(123456789), NumeroSuiviAleatoire::depuisEntier(123456789));
        self::assertNotSame(NumeroSuiviAleatoire::depuisEntier(1), NumeroSuiviAleatoire::depuisEntier(2));
        self::assertMatchesRegularExpression(self::FORMAT, NumeroSuiviAleatoire::depuisEntier(\PHP_INT_MAX));
    }

    #[Test]
    public function depuisEntierProduitLesCaracteresAttendus(): void
    {
        // Poids faibles en premier : 0 -> « 0 », 1 -> « 1 », 31 -> « Z ».
        self::assertSame('PN-0000-0000-0000', NumeroSuiviAleatoire::depuisEntier(0));
        self::assertSame('PN-1000-0000-0000', NumeroSuiviAleatoire::depuisEntier(1));
        self::assertSame('PN-Z000-0000-0000', NumeroSuiviAleatoire::depuisEntier(31));
        self::assertSame('PN-0100-0000-0000', NumeroSuiviAleatoire::depuisEntier(32));
    }
}
