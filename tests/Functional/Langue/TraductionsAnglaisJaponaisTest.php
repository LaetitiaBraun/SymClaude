<?php

declare(strict_types=1);

namespace App\Tests\Functional\Langue;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Anglais et japonais (ADR 0010, lot 3) : textes traduits, noms de notes, formats de prix par langue.
 */
final class TraductionsAnglaisJaponaisTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function pages(): iterable
    {
        yield 'accueil en' => ['/en/', 'en', 'Our grand pianos'];
        yield 'accueil ja' => ['/ja/', 'ja', 'グランドピアノのご紹介'];
        yield 'panier en' => ['/en/panier', 'en', 'Your basket is empty.'];
        yield 'panier ja' => ['/ja/panier', 'ja', 'カートは空です。'];
        yield 'connexion en' => ['/en/connexion', 'en', 'Forgotten your password?'];
        yield 'connexion ja' => ['/ja/connexion', 'ja', 'パスワードをお忘れですか？'];
        yield 'accueil fr' => ['/', 'fr', 'Nos pianos à queue'];
    }

    #[Test]
    #[DataProvider('pages')]
    public function laPageAfficheSesTextesDansLaLangue(string $url, string $langue, string $texte): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $url, [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));
        self::assertStringContainsString($texte, $crawler->filter('body')->text());
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function detailParLangue(): iterable
    {
        yield 'fr' => ['', 'Do dièse 2', "16\u{202F}500,00\u{00A0}€", 'Jouer de ce piano'];
        yield 'en' => ['/en', 'C sharp 2', '€16,500.00', 'Play this piano'];
        yield 'ja' => ['/ja', 'ド♯ 2', '€16,500.00', 'このピアノを弾く'];
    }

    #[Test]
    #[DataProvider('detailParLangue')]
    public function leDetailAfficheNotesPrixEtClavierDansLaLangue(string $prefixe, string $note, string $prix, string $titreClavier): void
    {
        $client = static::createClient();
        $piano = ProductFactory::createOne(['category' => CategoryFactory::createOne(), 'priceInCents' => 1_650_000, 'stock' => 3]);

        $crawler = $client->request('GET', $prefixe.'/piano/'.$piano->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString($prix, $crawler->filter('body')->text());
        self::assertStringContainsString($titreClavier, $crawler->filter('#clavier-titre')->text());
        self::assertCount(1, $crawler->filter('.clavier [aria-label="'.$note.'"]'), 'Le nom de la note est traduit.');
    }

    #[Test]
    public function lesNomsDeNotesAnglaisTransmisAuContrôleurSontEnLettres(): void
    {
        $client = static::createClient();
        $piano = ProductFactory::createOne(['category' => CategoryFactory::createOne()]);

        $crawler = $client->request('GET', '/en/piano/'.$piano->getId()->toRfc4122());

        $notes = json_decode((string) $crawler->filter('[data-controller="clavier"]')->attr('data-clavier-notes-value'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('C', $notes[0]);
        self::assertSame('B', $notes[11]);
    }
}
