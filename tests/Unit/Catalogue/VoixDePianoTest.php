<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalogue;

use App\Catalogue\VoixDePiano;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(VoixDePiano::class)]
final class VoixDePianoTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function descriptionsProvider(): iterable
    {
        yield 'longueur dans la description' => ['Piano de 212 cm, finition noir poli.', 212];
        yield 'première occurrence retenue' => ['De 188 cm, et non 250 cm.', 188];
        yield 'trop court, borné à 140' => ['Piano de 100 cm.', 140];
        yield 'trop long, borné à 310' => ['Piano de 999 cm.', 310];
        yield 'borne basse' => ['Piano de 140 cm.', 140];
        yield 'borne haute' => ['Piano de 310 cm.', 310];
    }

    #[Test]
    #[DataProvider('descriptionsProvider')]
    public function laLongueurEstLueDansLaDescription(string $description, int $attendu): void
    {
        self::assertSame($attendu, (new VoixDePiano())->longueurDepuis($description, 'peu-importe'));
    }

    #[Test]
    public function sansLongueurLaValeurEstDeterministeEtBornee(): void
    {
        $voix = new VoixDePiano();

        foreach ([null, '', 'Un beau piano.', 'Mesure 12 cm de large.'] as $description) {
            for ($i = 0; $i < 60; ++$i) {
                $id = \sprintf('0190f3a0-0000-7000-8000-%012d', $i);
                $longueur = $voix->longueurDepuis($description, $id);

                self::assertGreaterThanOrEqual(150, $longueur);
                self::assertLessThanOrEqual(280, $longueur);
                self::assertSame($longueur, $voix->longueurDepuis($description, $id), 'Même identifiant, même longueur.');
            }
        }
    }

    #[Test]
    public function lesIdentifiantsDonnentDesLongueursVaries(): void
    {
        $voix = new VoixDePiano();
        $valeurs = [];
        for ($i = 0; $i < 40; ++$i) {
            $valeurs[$voix->longueurDepuis(null, \sprintf('id-%d', $i))] = true;
        }

        self::assertGreaterThan(10, \count($valeurs));
    }
}
