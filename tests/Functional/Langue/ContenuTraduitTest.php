<?php

declare(strict_types=1);

namespace App\Tests\Functional\Langue;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\Langue;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\Commande\AidePanier;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Noms et descriptions des pianos et des catégories traduits (ADR 0010 § 2) : affichage public dans la langue,
 * repli sur le français, tri inchangé, commande passée depuis une page traduite.
 */
final class ContenuTraduitTest extends WebTestCase
{
    use AidePanier;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function langues(): iterable
    {
        yield 'fr' => ['', 'Grand queue', 'Pianos à queue', 'Description française.'];
        yield 'en' => ['/en', 'Concert grand', 'Grand pianos', 'English description.'];
        yield 'ja' => ['/ja', 'コンサートグランド', 'グランドピアノ', '日本語の説明です。'];
    }

    private function piano(): Product
    {
        return ProductFactory::createOne([
            'category' => CategoryFactory::createOne(['name' => 'Pianos à queue', 'nameEn' => 'Grand pianos', 'nameJa' => 'グランドピアノ']),
            'name' => 'Grand queue',
            'nameEn' => 'Concert grand',
            'nameJa' => 'コンサートグランド',
            'description' => 'Description française.',
            'descriptionEn' => 'English description.',
            'descriptionJa' => '日本語の説明です。',
            'priceInCents' => 1_650_000,
            'stock' => 3,
        ]);
    }

    #[Test]
    #[DataProvider('langues')]
    public function leCatalogueEtLeDetailAfficheLeContenuDansLaLangue(string $prefixe, string $nom, string $categorie, string $description): void
    {
        $client = static::createClient();
        $piano = $this->piano();

        $crawler = $client->request('GET', $prefixe.'/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertResponseIsSuccessful();
        self::assertSame($nom, trim($crawler->filter('.card__title')->text()));

        $crawler = $client->request('GET', $prefixe.'/piano/'.$piano->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSame($nom, trim($crawler->filter('h1')->text()));
        self::assertSame($categorie, trim($crawler->filter('.detail__category')->text()));
        self::assertSame($description, trim($crawler->filter('.description')->text()));
        self::assertStringContainsString($nom, $crawler->filter('title')->text());
    }

    #[Test]
    #[DataProvider('langues')]
    public function lePanierAfficheLeNomDansLaLangue(string $prefixe, string $nom, string $categorie, string $description): void
    {
        $client = static::createClient();
        $piano = $this->piano();
        $crawler = $client->request('GET', $prefixe.'/piano/'.$piano->getId()->toRfc4122());
        $composant = $crawler->filter('.add-to-cart')->first();
        $url = (string) $composant->attr('data-live-url-value');
        $client->request('POST', $url.'/add', ['data' => json_encode([
            'props' => json_decode((string) $composant->attr('data-live-props-value'), true),
            'updated' => new \stdClass(),
        ], \JSON_THROW_ON_ERROR)], server: [
            'HTTP_ACCEPT' => 'application/vnd.live-component+html',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
        self::assertResponseIsSuccessful();

        $crawler = $client->request('GET', $prefixe.'/panier');

        self::assertSame($nom, trim($crawler->filter('.cart-line__name')->text()));
        // Le composant Live rerendu après une action reste dans la langue (route `/ja/_components`).
        self::assertStringContainsString($nom, (string) $crawler->filter('.cart-line__qty')->attr('aria-label'));
    }

    #[Test]
    #[DataProvider('prefixesTraduits')]
    public function sansTraductionLeFrancaisEstAfficheAvecLangFr(string $prefixe): void
    {
        $client = static::createClient();
        $piano = ProductFactory::createOne([
            'category' => CategoryFactory::createOne(['name' => 'Pianos à queue']),
            'name' => 'Grand queue',
            'description' => 'Description française.',
            'stock' => 3,
        ]);

        $crawler = $client->request('GET', $prefixe.'/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertSame('Grand queue', trim($crawler->filter('.card__title')->text()));
        self::assertSame('fr', $crawler->filter('.card__title')->attr('lang'), 'Le repli se signale par lang="fr".');

        $crawler = $client->request('GET', $prefixe.'/piano/'.$piano->getId()->toRfc4122());
        self::assertSame('Grand queue', trim($crawler->filter('h1')->text()));
        self::assertSame('fr', $crawler->filter('h1')->attr('lang'));
        self::assertSame('fr', $crawler->filter('.detail__category')->attr('lang'));
        self::assertSame('Description française.', trim($crawler->filter('.description')->text()));
        self::assertSame('fr', $crawler->filter('.description')->attr('lang'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function prefixesTraduits(): iterable
    {
        yield 'en' => ['/en'];
        yield 'ja' => ['/ja'];
    }

    #[Test]
    public function lAttributLangDuContenuTraduitEstCeluiDeLaLangue(): void
    {
        $client = static::createClient();
        $this->piano();

        $crawler = $client->request('GET', '/ja/');

        self::assertSame('ja', $crawler->filter('.card__title')->attr('lang'));
    }

    #[Test]
    public function leTriDuCatalogueResteSurLeNomFrancaisDansToutesLesLangues(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        // Ordre alphabétique inverse en anglais : le tri doit rester celui du français (A avant B).
        ProductFactory::createOne(['category' => $categorie, 'name' => 'A piano', 'nameEn' => 'Zeta', 'nameJa' => 'ゼータ']);
        ProductFactory::createOne(['category' => $categorie, 'name' => 'B piano', 'nameEn' => 'Alpha', 'nameJa' => 'アルファ']);

        foreach (['/en/' => ['Zeta', 'Alpha'], '/ja/' => ['ゼータ', 'アルファ'], '/' => ['A piano', 'B piano']] as $url => $attendus) {
            $crawler = $client->request('GET', $url, [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
            self::assertSame($attendus, $crawler->filter('.card__title')->each(static fn ($n): string => trim($n->text())), $url);
        }
    }

    #[Test]
    public function uneCommandePasseeDepuisLaPageJaponaiseEstEnJaponaisEtGardeLeSnapshot(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $piano = $this->piano();
        $this->remplirPanier($client, $piano, 1);

        $crawler = $client->request('GET', '/ja/commande');
        self::assertResponseIsSuccessful();
        self::assertSame('コンサートグランド', trim($crawler->filter('.order-line__name')->text()));
        $client->submit($crawler->filter('form.checkout-form')->form());
        self::assertResponseRedirects();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $commande = $em->getRepository(Order::class)->findAll()[0];
        self::assertSame(Langue::Japonais, $commande->getLocale());

        // Le piano est ensuite renommé : l'historique affiche le snapshot tel quel, dans la langue de la commande.
        $em->clear();
        $em->find(Product::class, $piano->getId())->setNameJa('改名後')->setName('Renommé');
        $em->flush();

        foreach (['/ja', '', '/en'] as $prefixe) {
            $crawler = $client->request('GET', $prefixe.'/compte/commandes/'.$commande->getId()->toRfc4122());
            self::assertResponseIsSuccessful();
            self::assertSame('コンサートグランド', trim($crawler->filter('.order-line__name')->text()), 'Snapshot affiché tel quel sous '.$prefixe.'/.');
        }
    }

    #[Test]
    public function uneCommandePasseeEnFrancaisResteEnFrancais(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $this->remplirPanier($client, $this->piano(), 1);

        $crawler = $client->request('GET', '/commande');
        $client->submit($crawler->filter('form.checkout-form')->form());

        $commande = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findAll()[0];
        self::assertSame(Langue::Francais, $commande->getLocale());
        self::assertSame('Grand queue', $commande->getItems()->first()->getProductName());
    }
}
