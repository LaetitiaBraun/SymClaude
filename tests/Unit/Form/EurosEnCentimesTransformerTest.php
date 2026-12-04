<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form;

use App\Form\DataTransformer\EurosEnCentimesTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Exception\TransformationFailedException;

final class EurosEnCentimesTransformerTest extends TestCase
{
    /** @return iterable<string, array{string, int}> */
    public static function saisiesValides(): iterable
    {
        yield 'entier' => ['16500', 1_650_000];
        yield 'virgule' => ['16500,50', 1_650_050];
        yield 'point' => ['19.99', 1999];
        yield 'un chiffre décimal' => ['1,5', 150];
        yield 'espace insécable' => ["16\u{00A0}500,5", 1_650_050];
        yield 'fine insécable' => ["1\u{202F}000", 100_000];
        yield 'zéro' => ['0', 0];
        yield 'maximum' => ['9999999,99', 999_999_999];
        yield 'piège float' => ['0,29', 29];
        yield 'piège float 1,15' => ['1,15', 115];
        yield 'piège float 4,35' => ['4,35', 435];
        yield 'zéro avec décimales' => ['0,00', 0];
        yield 'zéros en tête' => ['007,05', 705];
        yield 'espaces autour' => ['  12,5 ', 1250];
        yield 'centimes seuls' => ['0,07', 7];
    }

    #[Test]
    #[DataProvider('saisiesValides')]
    public function convertitLesEurosEnCentimes(string $saisie, int $attendu): void
    {
        self::assertSame($attendu, (new EurosEnCentimesTransformer())->reverseTransform($saisie));
    }

    /** @return iterable<string, array{string}> */
    public static function saisiesInvalides(): iterable
    {
        yield 'lettres' => ['abc'];
        yield 'négatif' => ['-5'];
        yield 'trois décimales' => ['1,234'];
        yield 'au-dessus du plafond' => ['10000000'];
        yield 'notation scientifique' => ['1e3'];
        yield 'deux séparateurs' => ['1,2,3'];
        yield 'espaces seuls' => ['   '];
        yield 'saisie vide' => [''];
        yield 'séparateur sans décimale' => ['12,'];
        yield 'séparateur sans entier' => [',5'];
        yield 'symbole monétaire' => ['12 €'];
        yield 'plus de 7 chiffres' => ['12345678'];
        yield 'plafond dépassé d\'un centime' => ['9999999,999'];
    }

    #[Test]
    #[DataProvider('saisiesInvalides')]
    public function refuseLesSaisiesInvalides(string $saisie): void
    {
        $this->expectException(TransformationFailedException::class);
        (new EurosEnCentimesTransformer())->reverseTransform($saisie);
    }

    #[Test]
    public function afficheLesCentimesEnEuros(): void
    {
        $t = new EurosEnCentimesTransformer();
        self::assertSame('16500,50', $t->transform(1_650_050));
        self::assertSame('0,05', $t->transform(5));
        self::assertSame('', $t->transform(null));
    }

    #[Test]
    public function uneSaisieVideOuNulleEstRefuseeAvecUnMessageInvitant(): void
    {
        foreach (['', null] as $saisie) {
            try {
                (new EurosEnCentimesTransformer())->reverseTransform($saisie);
                self::fail('Une saisie vide doit lever une exception.');
            } catch (TransformationFailedException $e) {
                self::assertStringContainsString('obligatoire', (string) $e->getInvalidMessage());
            }
        }
    }

    #[Test]
    public function transformeRefuseUneValeurQuiNEstPasUnEntier(): void
    {
        $this->expectException(TransformationFailedException::class);
        (new EurosEnCentimesTransformer())->transform(19.99);
    }

    #[Test]
    public function reverseTransformeRefuseUneValeurQuiNEstPasUneChaine(): void
    {
        $this->expectException(TransformationFailedException::class);
        (new EurosEnCentimesTransformer())->reverseTransform(1999);
    }

    #[Test]
    public function lAllerRetourConserveLesCentimes(): void
    {
        $t = new EurosEnCentimesTransformer();
        foreach ([0, 1, 29, 99, 100, 101, 1999, 1_650_050, 999_999_999] as $centimes) {
            self::assertSame($centimes, $t->reverseTransform($t->transform($centimes)), 'Aller-retour pour '.$centimes.' centimes.');
        }
    }
}
