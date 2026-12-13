<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\MotifAnnulation;
use App\Enum\Transporteur;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

/**
 * `Transporteur` et `MotifAnnulation` se traduisent dans les trois langues, avec les vrais catalogues.
 */
final class LibellesDesEnumsDeCommandeTest extends TestCase
{
    private static function traducteur(string $langue): Translator
    {
        $traducteur = new Translator($langue);
        $traducteur->setFallbackLocales([]);
        $traducteur->addLoader('yaml', new YamlFileLoader());
        $traducteur->addResource('yaml', \dirname(__DIR__, 3).'/translations/messages+intl-icu.'.$langue.'.yaml', $langue, 'messages+intl-icu');

        return $traducteur;
    }

    /**
     * @return iterable<string, array{string, \UnitEnum}>
     */
    public static function valeurs(): iterable
    {
        foreach (['fr', 'en', 'ja'] as $langue) {
            foreach (Transporteur::cases() as $cas) {
                yield $langue.' / transporteur '.$cas->value => [$langue, $cas];
            }
            foreach (MotifAnnulation::cases() as $cas) {
                yield $langue.' / motif '.$cas->value => [$langue, $cas];
            }
        }
    }

    #[Test]
    #[DataProvider('valeurs')]
    public function chaqueValeurADuneTraductionNonVide(string $langue, Transporteur|MotifAnnulation $valeur): void
    {
        $libelle = $valeur->trans(self::traducteur($langue));

        self::assertNotSame('', $libelle);
        self::assertStringNotContainsString('commande.', $libelle, 'La clé brute ne doit pas s\'afficher (traduction manquante) : '.$langue);
    }

    #[Test]
    public function lesLibellesDifferentSelonLaLangue(): void
    {
        $fr = Transporteur::Pianissimo->trans(self::traducteur('fr'));
        $en = Transporteur::Pianissimo->trans(self::traducteur('en'));
        $ja = Transporteur::Pianissimo->trans(self::traducteur('ja'));

        self::assertSame('Transports Pianissimo', $fr);
        self::assertSame('Pianissimo Transport', $en);
        self::assertSame('ピアニッシモ運輸', $ja);
        self::assertSame('Annulée à votre demande', MotifAnnulation::Cliente->trans(self::traducteur('fr')));
    }
}
