<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataFixtures;

use App\DataFixtures\IdentifiantDeDemo;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class IdentifiantDeDemoTest extends TestCase
{
    #[Test]
    public function l_uuid_est_un_uuid_v7_valide_de_variante_rfc_4122(): void
    {
        $uuid = IdentifiantDeDemo::uuidV7('Atelier Kerlouan K155', 3);

        self::assertInstanceOf(UuidV7::class, $uuid, 'Le résultat doit être un UUIDv7.');
        self::assertSame(7, (int) $uuid->toRfc4122()[14], 'Le nombre de version doit être 7.');
        self::assertContains($uuid->toRfc4122()[19], ['8', '9', 'a', 'b'], 'La variante doit être RFC 4122.');
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $uuid->toRfc4122(),
        );
    }

    #[Test]
    public function le_resultat_est_deterministe(): void
    {
        self::assertTrue(
            IdentifiantDeDemo::uuidV7('Montclair M175', 2)->equals(IdentifiantDeDemo::uuidV7('Montclair M175', 2)),
            'Mêmes clé et rang : même UUID.',
        );
    }

    #[Test]
    public function les_uuid_croissent_avec_le_rang(): void
    {
        $precedent = null;
        foreach (range(0, 20) as $rang) {
            $uuid = IdentifiantDeDemo::uuidV7('cle-'.$rang, $rang)->toRfc4122();
            if (null !== $precedent) {
                self::assertGreaterThan($precedent, $uuid, 'Un rang plus grand doit donner un UUID plus grand.');
            }
            $precedent = $uuid;
        }
    }

    #[Test]
    public function des_cles_differentes_donnent_des_uuid_differents(): void
    {
        self::assertFalse(
            IdentifiantDeDemo::uuidV7('A', 0)->equals(IdentifiantDeDemo::uuidV7('B', 0)),
            'Deux clés différentes au même rang doivent donner des UUID différents.',
        );
    }

    #[Test]
    public function un_rang_negatif_est_refuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IdentifiantDeDemo::uuidV7('A', -1);
    }
}
