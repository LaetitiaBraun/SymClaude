<?php

declare(strict_types=1);

namespace App\Tests\Unit\Csp;

use App\Csp\AssainisseurRapportCsp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssainisseurRapportCsp::class)]
final class AssainisseurRapportCspTest extends TestCase
{
    #[Test]
    public function leDocumentEstReduitAuCheminSansChaineDeRequeteNiFragment(): void
    {
        $rapport = (new AssainisseurRapportCsp())->assainir(['csp-report' => [
            'document-uri' => 'http://localhost:8000/reinitialisation/xyz?token=SECRET#frag',
            'effective-directive' => 'script-src-elem',
            'violated-directive' => 'script-src-elem',
            'blocked-uri' => 'https://evil.example/x.js?a=SECRET',
            'source-file' => 'http://localhost:8000/assets/app.js?v=SECRET',
            'line-number' => 12,
            'script-sample' => 'alert(1)',
        ]]);

        self::assertSame('/reinitialisation/xyz', $rapport['document']);
        self::assertSame('https://evil.example', $rapport['ressource_bloquee']);
        self::assertSame('/assets/app.js', $rapport['fichier_source']);
        self::assertSame(12, $rapport['ligne']);
        self::assertStringNotContainsString('SECRET', json_encode($rapport, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('alert', json_encode($rapport, \JSON_THROW_ON_ERROR), 'script-sample ne doit jamais être conservé.');
    }

    #[Test]
    public function lesMotsClesEtLesUriDataSontReduits(): void
    {
        $assainisseur = new AssainisseurRapportCsp();

        self::assertSame('inline', $assainisseur->assainir(['csp-report' => ['blocked-uri' => 'inline']])['ressource_bloquee']);
        self::assertSame('data', $assainisseur->assainir(['csp-report' => ['blocked-uri' => 'data:text/javascript,alert(1)']])['ressource_bloquee']);
    }

    #[Test]
    public function lesChampsLongsSontTronquesEtLesCaracteresDeControleRetires(): void
    {
        $rapport = (new AssainisseurRapportCsp())->assainir(['csp-report' => [
            'effective-directive' => str_repeat('a', 1000)."\nFAUX",
        ]]);

        self::assertSame(AssainisseurRapportCsp::LONGUEUR_MAX, mb_strlen($rapport['directive']));
        self::assertStringNotContainsString("\n", $rapport['directive']);
    }

    #[Test]
    public function leFormatReportingApiEstAccepte(): void
    {
        $rapport = (new AssainisseurRapportCsp())->assainir([[
            'type' => 'csp-violation',
            'body' => ['documentURL' => 'http://localhost/?x=1', 'effectiveDirective' => 'img-src', 'blockedURL' => 'https://cdn.example/i.png'],
        ]]);

        self::assertSame('/', $rapport['document']);
        self::assertSame('img-src', $rapport['directive']);
        self::assertSame('https://cdn.example', $rapport['ressource_bloquee']);
    }

    #[Test]
    public function unContenuInvalideEstIgnore(): void
    {
        $assainisseur = new AssainisseurRapportCsp();

        self::assertNull($assainisseur->assainir(null));
        self::assertNull($assainisseur->assainir('texte'));
        self::assertNull($assainisseur->assainir(['autre' => 1]));
        self::assertNull($assainisseur->assainir(['csp-report' => []]));
    }
}
