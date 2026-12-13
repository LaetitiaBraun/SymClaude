<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Enum\Langue;
use App\Twig\DatesExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * Dates de commande et expirations de liens (ADR 0010 § 4) : filtres `date_site` / `date_heure_site`,
 * fuseau Europe/Brussels, selon la langue courante ; l'anglais suit le format britannique.
 */
#[CoversClass(DatesExtension::class)]
#[CoversClass(Langue::class)]
final class DatesParLangueTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function datesProvider(): iterable
    {
        yield 'fr' => ['fr', '8 déc. 2026', '8 déc. 2026, 15:30', '8 décembre 2026'];
        yield 'en' => ['en', '8 Dec 2026', '8 Dec 2026, 15:30', '8 December 2026'];
        yield 'ja' => ['ja', '2026/12/08', '2026/12/08 15:30', '2026年12月8日'];
    }

    #[Test]
    #[DataProvider('datesProvider')]
    public function lesDatesSontFormateesSelonLaLangue(string $langue, string $date, string $dateHeure, string $longue): void
    {
        $twig = new Environment(new ArrayLoader([
            'd' => "{{ d|date_site }}|{{ d|date_heure_site }}|{{ d|date_site('long') }}",
        ]));
        $twig->addExtension(new IntlExtension());
        $twig->addExtension(new AttributeExtension(DatesExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([DatesExtension::class => static fn (): DatesExtension => new DatesExtension(new Translator($langue))]));

        // 14:30 UTC = 15:30 à Bruxelles en hiver.
        $rendu = $twig->render('d', ['d' => new \DateTimeImmutable('2026-12-08 14:30:00', new \DateTimeZone('UTC'))]);

        self::assertSame($date.'|'.$dateHeure.'|'.$longue, $rendu);
    }

    #[Test]
    public function laLocaleDeFormatageDeLAnglaisEstBritannique(): void
    {
        self::assertSame('fr', Langue::Francais->localeDeFormatage());
        self::assertSame('en_GB', Langue::Anglais->localeDeFormatage());
        self::assertSame('ja', Langue::Japonais->localeDeFormatage());
    }
}
