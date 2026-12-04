<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Les messages flash d'EasyAdmin sont échappés (gabarit surchargé) : un nom saisi par un administrateur
 * ne peut pas injecter de HTML (XSS stockée).
 */
final class MessagesFlashEchappesTest extends WebTestCase
{
    use AideAdministration;
    use Factories;
    use ResetDatabase;

    private const NOM = '<b>x</b>';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->connecterAdministrateur($this->client);
    }

    private function assertFlashEchappe(Crawler $crawler): void
    {
        self::assertCount(1, $crawler->filter('#flash-messages'), 'Un flash est attendu.');
        $html = $crawler->filter('#flash-messages')->html();
        self::assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        self::assertStringNotContainsString('<b>x</b>', $html);
    }

    #[Test]
    public function leFlashDAjustementDeStockEchappeLeNomDuPiano(): void
    {
        $piano = ProductFactory::createOne(['stock' => 4, 'name' => self::NOM]);
        $url = self::url('pianos', $piano->getId(), '/ajuster-stock');
        $crawler = $this->client->request('GET', $url);
        $formulaire = $crawler->filter('form')->reduce(static fn (Crawler $f): bool => $f->filter('input[name$="[delta]"]')->count() > 0)->form();
        $formulaire['ajustement_stock[delta]'] = '3';
        $this->client->submit($formulaire);
        self::assertResponseRedirects();

        $this->assertFlashEchappe($this->client->followRedirect());
    }

    #[Test]
    public function leFlashDeSuppressionRefuseeEchappeLeNomDeLaCategorie(): void
    {
        $categorie = CategoryFactory::createOne(['name' => self::NOM]);
        ProductFactory::createOne(['category' => $categorie]);
        $crawler = $this->client->request('GET', '/admin/categories');
        $jeton = (string) $crawler->filter('input[name="token"]')->first()->attr('value');

        $this->client->request('POST', self::url('categories', $categorie->getId(), '/delete'), ['token' => $jeton]);
        self::assertResponseRedirects();

        $this->assertFlashEchappe($this->client->followRedirect());
        self::assertTrue($this->existeCategorie($categorie));
    }
}
