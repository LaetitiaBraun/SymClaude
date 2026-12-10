<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Enum\Langue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Règle d'internationalisation (ADR 0010 § 5) : chaque page légale existe dans toutes les langues du site, avec les
 * mêmes variables Twig (coordonnées de l'éditrice et de l'hébergeur) ; les versions traduites avertissent que seule
 * la version française fait foi. Les gabarits légaux restent exclus d'`AucunTexteEnDurTest` : leur prose est
 * volontairement écrite par langue, pas par clés.
 */
final class PagesLegalesParLangueTest extends TestCase
{
    private const PAGES = ['mentions_legales', 'donnees_personnelles'];
    private const VARIABLES = ['editrice_nom', 'editrice_email', 'hebergeur_nom', 'hebergeur_adresse'];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function gabarits(): iterable
    {
        foreach (self::PAGES as $page) {
            foreach (Langue::codes() as $code) {
                yield $page.'.'.$code => [$page, $code];
            }
        }
    }

    private static function chemin(string $page, string $code): string
    {
        return \dirname(__DIR__, 2).\sprintf('/templates/legal/%s.%s.html.twig', $page, $code);
    }

    #[Test]
    #[DataProvider('gabarits')]
    public function leGabaritExistePourChaqueLangue(string $page, string $code): void
    {
        self::assertFileExists(self::chemin($page, $code));
    }

    #[Test]
    public function aucunGabaritLegalNonLocaliseNeSubsiste(): void
    {
        foreach (self::PAGES as $page) {
            self::assertFileDoesNotExist(\dirname(__DIR__, 2).\sprintf('/templates/legal/%s.html.twig', $page));
        }
    }

    #[Test]
    #[DataProvider('gabarits')]
    public function lesVariablesDeLEditriceEtDeLHebergeurSontCommunesAuxTroisLangues(string $page, string $code): void
    {
        $contenu = (string) file_get_contents(self::chemin($page, $code));
        $reference = (string) file_get_contents(self::chemin($page, 'fr'));

        foreach (self::VARIABLES as $variable) {
            self::assertSame(
                str_contains($reference, $variable),
                str_contains($contenu, $variable),
                \sprintf('La variable « %s » doit être utilisée de la même façon dans %s.%s.', $variable, $page, $code),
            );
        }
    }

    #[Test]
    #[DataProvider('gabarits')]
    public function lesVersionsTraduitesPortentUnAvertissementAvecLienFrancais(string $page, string $code): void
    {
        $contenu = (string) file_get_contents(self::chemin($page, $code));

        if ('fr' === $code) {
            self::assertStringNotContainsString('legal__avertissement', $contenu);

            return;
        }
        self::assertStringContainsString('legal__avertissement', $contenu);
        self::assertMatchesRegularExpression('/path\(\'app_[a-z_]+\', \{_locale: \'fr\'\}\)/', $contenu);
        if ('ja' === $code) {
            self::assertStringContainsString('ネイティブスピーカー', $contenu, 'La version japonaise signale l\'absence de relecture.');
        }
    }
}
