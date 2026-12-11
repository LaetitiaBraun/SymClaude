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
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Filtre du catalogue par catégorie (ADR 0011 § 1 et 2) : `/?categorie=slug`, liens simples, 404 et pagination.
 */
#[CoversClass(CatalogueController::class)]
final class FiltreParCategorieTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return array{\App\Entity\Category, \App\Entity\Category} */
    private function deuxCategories(): array
    {
        $queue = CategoryFactory::createOne(['name' => 'Pianos à queue', 'slug' => 'pianos-a-queue', 'nameEn' => 'Grand pianos', 'nameJa' => 'グランドピアノ', 'forme' => FormeDePiano::Queue]);
        $droit = CategoryFactory::createOne(['name' => 'Pianos droits', 'slug' => 'pianos-droits', 'nameEn' => 'Upright pianos', 'nameJa' => 'アップライトピアノ', 'forme' => FormeDePiano::Droit]);
        ProductFactory::createOne(['name' => 'Grand Alpha', 'category' => $queue]);
        ProductFactory::createOne(['name' => 'Droit Bravo', 'category' => $droit]);

        return [$queue, $droit];
    }

    #[Test]
    public function leFiltreNAfficheQueLesPianosDeLaCategorie(): void
    {
        $this->deuxCategories();

        $this->client->request('GET', '/', ['categorie' => 'pianos-droits'], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'li.card', 'Un seul piano dans la catégorie.');
        self::assertSelectorTextContains('li.card', 'Droit Bravo');
        self::assertSelectorTextContains('h1', 'Pianos droits', 'Le titre est le nom de la catégorie.');
        self::assertSelectorTextContains('title', 'Pianos droits — Maison Clavier');
    }

    #[Test]
    public function lesPianosInactifsRestentCachesDansLeFiltre(): void
    {
        [, $droit] = $this->deuxCategories();
        ProductFactory::createOne(['name' => 'Droit Retiré', 'category' => $droit, 'active' => false]);

        $this->client->request('GET', '/', ['categorie' => 'pianos-droits'], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertSelectorCount(1, 'li.card', 'Le piano inactif ne doit pas apparaître.');
    }

    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function langues(): iterable
    {
        yield 'français' => ['/', 'fr', 'Tous les pianos', 'Pianos droits', 'Catégories'];
        yield 'anglais' => ['/en/', 'en', 'All pianos', 'Upright pianos', 'Categories'];
        yield 'japonais' => ['/ja/', 'ja', 'すべてのピアノ', 'アップライトピアノ', 'カテゴリー'];
    }

    #[Test]
    #[DataProvider('langues')]
    public function leFiltreAfficheLesLiensTraduitsAvecAriaCurrent(string $chemin, string $langue, string $tous, string $droit, string $libelle): void
    {
        $this->deuxCategories();
        $prefixe = '/' === $chemin ? '' : rtrim($chemin, '/');

        $crawler = $this->client->request('GET', $chemin, ['categorie' => 'pianos-droits'], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'nav.filtre-categories', 'Le filtre doit s\'afficher avec deux catégories.');
        self::assertSame($libelle, $crawler->filter('nav.filtre-categories')->attr('aria-label'), 'Libellé du filtre traduit.');
        $liens = $crawler->filter('nav.filtre-categories a');
        self::assertCount(3, $liens, '« Tous » plus une entrée par catégorie.');

        self::assertSame($tous, trim($liens->eq(0)->text()));
        self::assertSame($prefixe.'/', $liens->eq(0)->attr('href'), '« Tous » pointe vers l\'accueil de la langue, sans paramètre.');
        self::assertNull($liens->eq(0)->attr('aria-current'), '« Tous » n\'est pas courant dans une vue filtrée.');

        self::assertSame($prefixe.'/?categorie=pianos-a-queue', $liens->eq(1)->attr('href'), 'Le slug reste français dans toutes les langues.');
        self::assertNull($liens->eq(1)->attr('aria-current'));

        self::assertSame($droit, trim($liens->eq(2)->text()), 'Nom traduit de la catégorie.');
        self::assertSame($langue, $liens->eq(2)->attr('lang'), 'Attribut lang du nom traduit.');
        self::assertSame('page', $liens->eq(2)->attr('aria-current'), 'La catégorie courante porte aria-current.');
        self::assertSame($prefixe.'/?categorie=pianos-droits', $liens->eq(2)->attr('href'));
    }

    #[Test]
    public function surLAccueilSansFiltreTousEstCourant(): void
    {
        $this->deuxCategories();

        $crawler = $this->client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertSame('page', $crawler->filter('nav.filtre-categories a')->eq(0)->attr('aria-current'));
        self::assertSelectorCount(1, 'nav.filtre-categories [aria-current]', 'Une seule entrée courante.');
        self::assertSelectorCount(2, 'li.card', 'Sans filtre, tous les pianos.');
    }

    #[Test]
    public function leFiltreEstMasqueAvecUneSeuleCategorie(): void
    {
        $categorie = CategoryFactory::createOne(['slug' => 'seule']);
        ProductFactory::createOne(['category' => $categorie]);

        $this->client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('nav.filtre-categories', 'Pas de filtre avec une seule catégorie.');
    }

    #[Test]
    public function uneCategorieSansPianoActifNApparaitPasDansLeFiltre(): void
    {
        $this->deuxCategories();
        ProductFactory::createOne(['category' => CategoryFactory::createOne(['name' => 'Zéro actif', 'slug' => 'zero-actif']), 'active' => false]);

        $crawler = $this->client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertCount(3, $crawler->filter('nav.filtre-categories a'), 'La catégorie sans piano actif n\'est pas proposée.');
        self::assertStringNotContainsString('Zéro actif', $crawler->filter('nav.filtre-categories')->text());
    }

    #[Test]
    public function unSlugInconnuDonne404(): void
    {
        $this->deuxCategories();

        $this->client->request('GET', '/', ['categorie' => 'inexistante'], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(404, 'Un slug bien formé mais inconnu doit donner 404.');
    }

    /** @return iterable<string, array{string}> */
    public static function slugsMalFormes(): iterable
    {
        yield 'majuscules' => ['Pianos-Droits'];
        yield 'espace' => ['pianos droits'];
        yield 'injection' => ["x' OR '1'='1"];
        yield 'trop long' => [str_repeat('a', 101)];
    }

    #[Test]
    #[DataProvider('slugsMalFormes')]
    public function unSlugMalFormeDonne404(string $slug): void
    {
        $this->deuxCategories();

        $this->client->request('GET', '/', ['categorie' => $slug], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(404, 'Un slug mal formé doit donner 404.');
    }

    #[Test]
    public function unParametreCategorieVideDonne404(): void
    {
        $this->deuxCategories();

        $this->client->request('GET', '/', ['categorie' => ''], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(404, '`?categorie=` vide n\'est pas un slug connu : 404 (choix de la session principale le 2026-12-11 : aucun lien du site ne produit cette URL, cohérent avec un slug inconnu).');
    }

    #[Test]
    public function uneCategorieSansPianoActifDonne200AvecUnMessage(): void
    {
        $this->deuxCategories();
        $vide = CategoryFactory::createOne(['name' => 'Pianos vides', 'slug' => 'pianos-vides']);
        ProductFactory::createOne(['category' => $vide, 'active' => false]);

        $this->client->request('GET', '/', ['categorie' => 'pianos-vides'], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful('Un lien gardé ne doit pas devenir une erreur.');
        self::assertSelectorCount(0, 'li.card');
        self::assertSelectorTextContains('main', 'Aucun piano dans cette catégorie pour le moment.');
        self::assertSelectorTextContains('h1', 'Pianos vides');
    }

    #[Test]
    #[DataProvider('messagesVides')]
    public function leMessageDeCategorieVideEstTraduit(string $chemin, string $message): void
    {
        $vide = CategoryFactory::createOne(['name' => 'Vide', 'slug' => 'vide']);
        ProductFactory::createOne(['category' => $vide, 'active' => false]);

        $this->client->request('GET', $chemin, ['categorie' => 'vide']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $message);
    }

    /** @return iterable<string, array{string, string}> */
    public static function messagesVides(): iterable
    {
        yield 'anglais' => ['/en/', 'No piano in this category at the moment.'];
        yield 'japonais' => ['/ja/', '現在このカテゴリーのピアノはありません。'];
    }

    #[Test]
    public function laPaginationFiltreeGardeLaCategorieEtLes404AuDela(): void
    {
        [, $droit] = $this->deuxCategories();
        ProductFactory::createMany(13, ['category' => $droit]);

        $crawler = $this->client->request('GET', '/', ['categorie' => 'pianos-droits'], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(12, 'li.card', 'Douze cartes sur la première page (14 pianos droits au total).');
        $suivant = $crawler->filter('nav.pagination a[rel="next"]');
        self::assertCount(1, $suivant);
        $href = html_entity_decode((string) $suivant->attr('href'));
        parse_str((string) parse_url($href, \PHP_URL_QUERY), $parametres);
        self::assertSame('/', parse_url($href, \PHP_URL_PATH));
        self::assertEquals(['categorie' => 'pianos-droits', 'page' => '2'], $parametres, 'Le lien suivant garde la catégorie (ordre des paramètres indifférent).');

        $crawler = $this->client->request('GET', '/', ['categorie' => 'pianos-droits', 'page' => 2], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertSelectorCount(2, 'li.card', 'La page 2 ne contient que le reste de la catégorie (pas les pianos à queue).');
        $precedent = $crawler->filter('nav.pagination a[rel="prev"]');
        $href = html_entity_decode((string) $precedent->attr('href'));
        parse_str((string) parse_url($href, \PHP_URL_QUERY), $parametres);
        self::assertSame('pianos-droits', $parametres['categorie'] ?? null, 'Le lien précédent garde la catégorie.');
        self::assertSame('1', $parametres['page'] ?? '1', 'Le lien précédent mène à la page 1.');

        $this->client->request('GET', '/', ['categorie' => 'pianos-droits', 'page' => 3], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertResponseStatusCodeSame(404, 'Au-delà de la dernière page filtrée : 404.');
    }

    #[Test]
    public function lePagesCountSeCalculeSurLEnsembleFiltre(): void
    {
        $this->deuxCategories();
        ProductFactory::createMany(12, ['category' => CategoryFactory::createOne(['slug' => 'beaucoup'])]);

        // 1 piano à queue seulement : pas de pagination, et la page 2 n'existe pas.
        $this->client->request('GET', '/', ['categorie' => 'pianos-a-queue', 'page' => 2], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function leSelecteurDeLangueEtLesHreflangGardentCategorieEtPage(): void
    {
        [, $droit] = $this->deuxCategories();
        ProductFactory::createMany(13, ['category' => $droit]);

        $crawler = $this->client->request('GET', '/', ['categorie' => 'pianos-droits', 'page' => 2], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        $liens = array_map(static fn (string $h): string => html_entity_decode($h), $crawler->filter('.lang-switch a')->each(static fn ($a): string => (string) $a->attr('href')));
        self::assertContains('/en/?categorie=pianos-droits&page=2', $liens, 'Le sélecteur anglais garde le filtre et la page.');
        self::assertContains('/ja/?categorie=pianos-droits&page=2', $liens, 'Le sélecteur japonais garde le filtre et la page.');

        $alternatives = array_map(static fn (string $h): string => html_entity_decode($h), $crawler->filter('link[rel="alternate"]')->each(static fn ($l): string => (string) $l->attr('href')));
        $avecFiltre = array_filter($alternatives, static fn (string $h): bool => str_contains($h, 'categorie=pianos-droits') && str_contains($h, 'page=2'));
        self::assertCount(\count($alternatives), $avecFiltre, 'Tous les hreflang gardent la catégorie et la page.');
        self::assertNotEmpty($alternatives);
    }

    #[Test]
    public function leSelecteurSousUnPrefixeDeLangueGardeLeFiltre(): void
    {
        $this->deuxCategories();

        $crawler = $this->client->request('GET', '/ja/', ['categorie' => 'pianos-a-queue']);

        $liens = array_map(static fn (string $h): string => html_entity_decode($h), $crawler->filter('.lang-switch a')->each(static fn ($a): string => (string) $a->attr('href')));
        self::assertContains('/?categorie=pianos-a-queue', $liens, 'Retour au français avec le filtre.');
        self::assertContains('/en/?categorie=pianos-a-queue', $liens);
    }

    #[Test]
    public function uneAdresseAvecCategorieNEstJamaisRedirigeeSelonAcceptLanguage(): void
    {
        $this->deuxCategories();

        $this->client->request('GET', '/', ['categorie' => 'pianos-droits'], [], ['HTTP_ACCEPT_LANGUAGE' => 'ja']);

        self::assertResponseStatusCodeSame(200, 'Une URL avec chaîne de requête n\'est pas redirigée.');
        self::assertNull($this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function laFicheDUnPianoOffreUnLienDeRetourVersSaCategorie(): void
    {
        [, $droit] = $this->deuxCategories();
        $piano = ProductFactory::createOne(['name' => 'Droit Charlie', 'category' => $droit]);

        $crawler = $this->client->request('GET', '/piano/'.$piano->getId()->toRfc4122(), [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        $lien = $crawler->filter('p.back-link a[href*="categorie="]');
        self::assertCount(1, $lien);
        self::assertSame('/?categorie=pianos-droits', $lien->attr('href'));
        self::assertStringContainsString('Pianos droits', $lien->text(), 'Le lien porte le nom de la catégorie.');
    }

    #[Test]
    public function leLienDeRetourDeLaFicheEstTraduit(): void
    {
        [, $droit] = $this->deuxCategories();
        $piano = ProductFactory::createOne(['category' => $droit]);

        $crawler = $this->client->request('GET', '/en/piano/'.$piano->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $lien = $crawler->filter('p.back-link a[href*="categorie="]');
        self::assertSame('/en/?categorie=pianos-droits', $lien->attr('href'));
        self::assertStringContainsString('Upright pianos', $lien->text());
        self::assertSame('en', $lien->attr('lang'));
    }

    #[Test]
    public function lIntroDeLaVueFiltreeDependDeLaForme(): void
    {
        $this->deuxCategories();

        $this->client->request('GET', '/', ['categorie' => 'pianos-droits'], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertSelectorTextContains('.intro__lede', 'De la console au piano droit de concert');

        $this->client->request('GET', '/', ['categorie' => 'pianos-a-queue'], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertSelectorTextContains('.intro__lede', 'Du crapaud au grand queue de concert');
    }
}
