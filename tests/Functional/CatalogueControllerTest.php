<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Controller\CatalogueController;
use App\Enum\FormeDePiano;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(CatalogueController::class)]
final class CatalogueControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function leCatalogueNAfficheQueLesProduitsActifs(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['name' => 'Valdorne Actif', 'category' => $categorie]);
        ProductFactory::createOne(['name' => 'Kerlouan Inactif', 'category' => $categorie, 'active' => false]);

        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful('Le catalogue doit répondre 200.');
        self::assertSelectorCount(1, 'li.card', 'Seul le produit actif doit être listé.');
        self::assertStringContainsString('Valdorne Actif', (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString('Kerlouan Inactif', (string) $client->getResponse()->getContent(), 'Un produit inactif ne doit jamais apparaître.');
    }

    #[Test]
    public function leCatalogueAfficheLePrixFormateEtLeBadgeDeRupture(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Montclair Épuisé', 'priceInCents' => 1_650_000, 'stock' => 0]);

        $crawler = $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSame("16\u{202F}500,00\u{00A0}€", trim($crawler->filter('li.card .price')->text()), 'Le prix doit être formaté depuis les centimes.');
        self::assertSelectorTextContains('li.card .badge--out', 'En rupture de stock', 'Le badge de rupture doit s\'afficher.');
    }

    #[Test]
    public function unProduitEnStockNAffichePasLeBadgeDeRupture(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['stock' => 3]);

        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertSelectorNotExists('li.card .badge--out', 'Pas de badge de rupture pour un produit en stock.');
    }

    #[Test]
    public function lesProduitsSontTriesParOrdreAlphabetique(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        foreach (['Cérès', 'Bellevue', 'Valdorne', 'Alpha'] as $nom) {
            ProductFactory::createOne(['name' => $nom, 'category' => $categorie]);
        }

        $crawler = $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        $noms = $crawler->filter('li.card .card__title')->each(static fn ($n): string => trim($n->text()));

        self::assertSame(['Alpha', 'Bellevue', 'Cérès', 'Valdorne'], $noms, 'Les noms doivent être triés par ordre alphabétique.');
    }

    #[Test]
    public function laPaginationAfficheDouzeCartesPuisLeReste(): void
    {
        $client = static::createClient();
        ProductFactory::createMany(13, ['category' => CategoryFactory::createOne()]);

        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(12, 'li.card', 'La page 1 doit contenir 12 cartes.');
        self::assertSelectorExists('nav.pagination a[rel="next"]', 'Un lien « Suivant » est attendu.');

        $client->request('GET', '/?page=2');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'li.card', 'La page 2 doit contenir 1 carte.');
        self::assertSelectorExists('nav.pagination a[rel="prev"]', 'Un lien « Précédent » est attendu.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesInvalidesProvider(): iterable
    {
        yield 'page zéro' => ['/?page=0'];
        yield 'page non numérique' => ['/?page=abc'];
        yield 'page hors bornes' => ['/?page=999'];
    }

    #[Test]
    #[DataProvider('pagesInvalidesProvider')]
    public function uneNumerotationDePageInvalideRepond404(string $url): void
    {
        $client = static::createClient();
        ProductFactory::createMany(13, ['category' => CategoryFactory::createOne()]);

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(404, \sprintf('%s doit répondre 404.', $url));
    }

    #[Test]
    public function leDetailDUnProduitActifAfficheNomPrixEtLienRetour(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Orfèvre O278', 'priceInCents' => 18_000_000, 'stock' => 2]);

        $crawler = $client->request('GET', '/piano/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Orfèvre O278');
        self::assertSelectorTextContains('.price', "180\u{202F}000,00\u{00A0}€", 'Le prix formaté doit figurer sur la fiche.');
        self::assertSelectorTextContains('.badge--in', 'En stock');
        self::assertSame('/', $crawler->selectLink('← Retour au catalogue')->attr('href'), 'Le lien retour doit pointer vers le catalogue.');
    }

    #[Test]
    public function leDetailAfficheLeBadgeDeRuptureQuandLeStockEstNul(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 0]);

        $client->request('GET', '/piano/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.badge--out', 'En rupture de stock');
    }

    #[Test]
    public function leDetailDUnProduitInactifRepond404(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['active' => false]);

        $client->request('GET', '/piano/'.$produit->getId());

        self::assertResponseStatusCodeSame(404, 'Un produit inactif ne doit pas être accessible.');
    }

    #[Test]
    public function leDetailDUnUuidInconnuRepond404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/piano/0192a3b4-c5d6-7e8f-9a0b-1c2d3e4f5a6b');

        self::assertResponseStatusCodeSame(404, 'Un UUID inconnu doit répondre 404.');
    }

    #[Test]
    public function leDetailAvecUnIdentifiantNonUuidRepond404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/piano/abc');

        self::assertResponseStatusCodeSame(404, 'Un identifiant qui n\'est pas un UUID doit répondre 404.');
    }

    #[Test]
    public function unProduitSansImageAfficheLImageDeRemplacement(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['imageFilename' => null]);

        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('li.card .placeholder', 'L\'image de remplacement est attendue dans la liste.');
        self::assertSelectorNotExists('li.card img', 'Aucune balise img sans image.');

        $client->request('GET', '/piano/'.$produit->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.detail__media .placeholder', 'L\'image de remplacement est attendue sur la fiche.');
    }

    #[Test]
    public function unProduitAvecImagePointeVersLeCacheLiip(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['imageFilename' => 'inexistant.jpg']);

        $crawler = $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        $src = (string) $crawler->filter('li.card img')->attr('src');
        self::assertStringContainsString('/media/cache/', $src, 'L\'URL doit passer par le cache Liip.');
        self::assertStringContainsString('inexistant.jpg', $src);
    }

    #[Test]
    public function leCatalogueExposeLeBoutonSonEtLaLongueurDesPianos(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createOne(['name' => 'Valdorne Son', 'category' => $categorie, 'description' => 'Piano de 212 cm, finition noir poli.']);

        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button.son-toggle[aria-pressed="false"]', 'Le bouton son est coupé par défaut.');
        self::assertSelectorExists('li.card[data-piano-son-longueur-value="212"]', 'La longueur lue dans la description doit être exposée.');
    }

    #[Test]
    public function leDetailExposeLeClavierJouable(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Valdorne Clavier', 'description' => 'Piano de 212 cm, finition noir poli.']);

        $client->request('GET', '/piano/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('section.clavier[data-controller="clavier"][data-clavier-longueur-value="212"]');
        self::assertSelectorExists('section.clavier button[aria-pressed="false"]', 'Le clavier est désactivé par défaut.');
        self::assertSelectorCount(49, 'section.clavier .clavier__touches button');
        self::assertSelectorExists('.clavier__touches[role="group"][aria-label="Clavier du piano Valdorne Clavier"]');
        self::assertSelectorCount(29, '.clavier__touche--blanche');
        self::assertSelectorCount(20, '.clavier__touche--noire');
        self::assertSelectorExists('.clavier__touches button[aria-label="Do 2"][data-note="36"]');
        self::assertSelectorExists('.clavier__touches button[aria-label="Do 6"][data-note="84"]');
        self::assertSelectorExists('.clavier__touches button[aria-label="La 4"][data-note="69"]');
        self::assertSelectorExists('.clavier__touches button[aria-label="Do dièse 4"]');
        self::assertSelectorNotExists('.clavier__octave', 'Plus d\'indicateur d\'octave : toutes les touches sont reliées au clavier.');
        self::assertSelectorCount(29, '.clavier__touche--blanche[data-code]');
        self::assertSelectorCount(20, '.clavier__touche--noire[data-code-maj]');
        self::assertSelectorExists('.clavier__touches button[aria-label="Do 2"][data-code="Digit1"]');
        self::assertSelectorExists('.clavier__touches button[aria-label="Do 6"][data-code="KeyL"]');
        self::assertSelectorExists('.clavier__touches button[aria-label="Do dièse 4"][data-code-maj="KeyT"]');
        self::assertSelectorTextContains('.clavier__aide', 'Maj');
        self::assertSelectorTextContains('.clavier__aide', 'pavé numérique');
        self::assertSelectorTextContains('.clavier__aide', "s'il y en a une");
        self::assertSelectorNotExists('[data-controller~="piano-son"]', 'Pas de son au survol sur la page détail (choix de l\'utilisatrice) : on y joue au clavier.');
    }

    #[Test]
    public function leCatalogueExposeLaFormeEtLaCoteDesPianosDroitsEtAQueue(): void
    {
        $client = static::createClient();
        $queue = CategoryFactory::createOne(['forme' => FormeDePiano::Queue, 'slug' => 'a-queue']);
        $droit = CategoryFactory::createOne(['forme' => FormeDePiano::Droit, 'slug' => 'droits']);
        ProductFactory::createOne(['name' => 'Grand Son', 'category' => $queue, 'description' => 'Piano de 212 cm.']);
        ProductFactory::createOne(['name' => 'Droit Son', 'category' => $droit, 'description' => 'Piano droit de 121 cm.']);

        $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('li.card[data-piano-son-forme-value="queue"][data-piano-son-longueur-value="212"]', 'Le piano à queue expose la forme « queue » et sa cote.');
        self::assertSelectorExists('li.card[data-piano-son-forme-value="droit"][data-piano-son-longueur-value="121"]', 'Le piano droit expose la forme « droit » et sa cote.');
    }

    #[Test]
    #[DataProvider('formesProvider')]
    public function leDetailExposeLaFormeEtLaCoteDuClavier(FormeDePiano $forme, string $description, string $cote): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne(['forme' => $forme, 'slug' => 'forme-test']);
        $produit = ProductFactory::createOne(['category' => $categorie, 'description' => $description]);

        $client->request('GET', '/piano/'.$produit->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('section.clavier[data-clavier-forme-value="%s"][data-clavier-longueur-value="%s"]', $forme->value, $cote));
    }

    /**
     * @return iterable<string, array{FormeDePiano, string, string}>
     */
    public static function formesProvider(): iterable
    {
        yield 'piano à queue' => [FormeDePiano::Queue, 'Piano de 212 cm.', '212'];
        yield 'piano droit' => [FormeDePiano::Droit, 'Piano droit de 121 cm.', '121'];
    }
}
