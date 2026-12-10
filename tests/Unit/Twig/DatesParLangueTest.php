<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;

/**
 * Dates de commande et expirations de liens (ADR 0010 § 4) : `format_date` / `format_datetime` de `twig/intl-extra`,
 * fuseau Europe/Brussels, selon la langue courante. Les gabarits du projet emploient ces mêmes arguments.
 */
final class DatesParLangueTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function datesProvider(): iterable
    {
        yield 'fr' => ['fr', '8 déc. 2026', '8 déc. 2026, 15:30'];
        yield 'en' => ['en', 'Dec 8, 2026', "Dec 8, 2026, 3:30\u{202F}PM"];
        yield 'ja' => ['ja', '2026/12/08', '2026/12/08 15:30'];
    }

    #[Test]
    #[DataProvider('datesProvider')]
    public function lesDatesSontFormateesSelonLaLangue(string $langue, string $date, string $dateHeure): void
    {
        $twig = new Environment(new ArrayLoader([
            'd' => "{{ d|format_date('medium', timezone: 'Europe/Brussels', locale: l) }}|{{ d|format_datetime('medium', 'short', timezone: 'Europe/Brussels', locale: l) }}",
        ]));
        $twig->addExtension(new IntlExtension());

        // 14:30 UTC = 15:30 à Bruxelles en hiver.
        $rendu = $twig->render('d', ['d' => new \DateTimeImmutable('2026-12-08 14:30:00', new \DateTimeZone('UTC')), 'l' => $langue]);

        self::assertSame($date.'|'.$dateHeure, $rendu);
    }
}
