<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\CategoryCrudController;
use App\Controller\Admin\OrderCrudController;
use App\Controller\Admin\ProductCrudController;
use App\Enum\Langue;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Traductions dans le back-office (ADR 0010 § 2) : onglets Français / English / 日本語, saisie facultative,
 * colonne des traductions manquantes, langue de la commande en lecture seule. Le back-office reste en français.
 */
#[CoversClass(ProductCrudController::class)]
#[CoversClass(CategoryCrudController::class)]
#[CoversClass(OrderCrudController::class)]
final class TraductionsAdministrationTest extends WebTestCase
{
    use AideAdministration;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->connecterAdministrateur($this->client);
    }

    /** @return array<string, mixed>|false */
    private function ligne(string $table, string $nom): array|false
    {
        return self::connexionSql()->fetchAssociative('SELECT * FROM '.$table.' WHERE name = :n', ['n' => $nom]);
    }

    #[Test]
    public function leFormulaireDuPianoPropose_troisOngletsDeLangue(): void
    {
        $crawler = $this->client->request('GET', '/admin/pianos/new');

        self::assertResponseIsSuccessful();
        $onglets = array_map('trim', $crawler->filter('.form-tabs .nav-link, .nav-tabs .nav-link')->each(static fn ($n): string => $n->text()));
        self::assertContains('Français', $onglets);
        self::assertContains('English', $onglets);
        self::assertContains('日本語', $onglets);
        foreach (['nameEn', 'descriptionEn', 'nameJa', 'descriptionJa'] as $champ) {
            self::assertCount(1, $crawler->filter('[name="Product['.$champ.']"]'), $champ);
        }
    }

    #[Test]
    public function laCreationEnregistreLesTraductions(): void
    {
        $categorie = CategoryFactory::createOne();
        $crawler = $this->client->request('GET', '/admin/pianos/new');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = 'Piano traduit';
        $formulaire['Product[category]'] = $categorie->getId()->toRfc4122();
        $formulaire['Product[priceInCents]'] = '1000';
        $formulaire['Product[stock]'] = '1';
        $formulaire['Product[description]'] = 'Description.';
        $formulaire['Product[nameEn]'] = 'Translated piano';
        $formulaire['Product[descriptionEn]'] = 'English text.';
        $formulaire['Product[nameJa]'] = '翻訳されたピアノ';
        $formulaire['Product[descriptionJa]'] = '日本語の説明です。';

        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        $ligne = $this->ligne('product', 'Piano traduit');
        self::assertSame('Translated piano', $ligne['name_en']);
        self::assertSame('English text.', $ligne['description_en']);
        self::assertSame('翻訳されたピアノ', $ligne['name_ja']);
        self::assertSame('日本語の説明です。', $ligne['description_ja']);
    }

    #[Test]
    public function lesTraductionsVidesSontFacultativesEtStockeesCommeNulles(): void
    {
        $categorie = CategoryFactory::createOne();
        $crawler = $this->client->request('GET', '/admin/pianos/new');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = 'Piano sans traduction';
        $formulaire['Product[category]'] = $categorie->getId()->toRfc4122();
        $formulaire['Product[priceInCents]'] = '1000';
        $formulaire['Product[stock]'] = '1';

        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        $ligne = $this->ligne('product', 'Piano sans traduction');
        self::assertNull($ligne['name_en']);
        self::assertNull($ligne['name_ja']);
        self::assertNull($ligne['description_en']);
        self::assertNull($ligne['description_ja']);
    }

    #[Test]
    public function leNomFrancaisResteObligatoireEtLesTraductionsSontBornees(): void
    {
        $categorie = CategoryFactory::createOne();
        $crawler = $this->client->request('GET', '/admin/pianos/new');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = '';
        $formulaire['Product[category]'] = $categorie->getId()->toRfc4122();
        $formulaire['Product[priceInCents]'] = '1000';
        $formulaire['Product[stock]'] = '1';
        $formulaire['Product[nameEn]'] = 'Seulement en anglais';
        $this->client->submit($formulaire);
        self::assertResponseStatusCodeSame(422, 'Sans nom français, la création est refusée même avec un nom anglais.');

        $crawler = $this->client->request('GET', '/admin/pianos/new');
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = 'Piano nom long';
        $formulaire['Product[category]'] = $categorie->getId()->toRfc4122();
        $formulaire['Product[priceInCents]'] = '1000';
        $formulaire['Product[stock]'] = '1';
        $formulaire['Product[nameJa]'] = str_repeat('あ', 256);
        $this->client->submit($formulaire);
        self::assertResponseStatusCodeSame(422, 'Un nom japonais de plus de 255 caractères est refusé.');
        self::assertFalse($this->ligne('product', 'Piano nom long'));
    }

    #[Test]
    public function lEditionModifieUneTraductionSansToucherAuFrancais(): void
    {
        $piano = ProductFactory::createOne(['name' => 'Piano français', 'nameEn' => 'Old name']);

        $crawler = $this->client->request('GET', self::url('pianos', $piano->getId(), '/edit'));
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[nameEn]'] = 'New name';
        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        $ligne = $this->ligne('product', 'Piano français');
        self::assertSame('New name', $ligne['name_en']);
    }

    #[Test]
    public function laListeIndiqueLesTraductionsManquantes(): void
    {
        ProductFactory::createOne(['name' => 'Piano complet', 'description' => null, 'nameEn' => 'Complete', 'nameJa' => '完全']);
        ProductFactory::createOne(['name' => 'Piano sans japonais', 'description' => null, 'nameEn' => 'No Japanese', 'nameJa' => null]);

        $crawler = $this->client->request('GET', '/admin/pianos');

        self::assertResponseIsSuccessful();
        $lignes = $crawler->filter('tbody tr')->each(static fn ($n): string => (string) preg_replace('/\s+/', ' ', trim($n->text())));
        $complet = array_values(array_filter($lignes, static fn (string $l): bool => str_contains($l, 'Piano complet')))[0];
        $incomplet = array_values(array_filter($lignes, static fn (string $l): bool => str_contains($l, 'Piano sans japonais')))[0];
        self::assertStringContainsString('—', $complet);
        self::assertStringContainsString('日本語', $incomplet);
    }

    #[Test]
    public function lesCategoriesSeTraduisentAussi(): void
    {
        $crawler = $this->client->request('GET', '/admin/categories/new');
        $formulaire = $crawler->filter('form[name="Category"]')->form();
        $formulaire['Category[name]'] = 'Pianos droits';
        $formulaire['Category[nameEn]'] = 'Upright pianos';
        $formulaire['Category[nameJa]'] = 'アップライトピアノ';

        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        $ligne = $this->ligne('category', 'Pianos droits');
        self::assertSame('Upright pianos', $ligne['name_en']);
        self::assertSame('アップライトピアノ', $ligne['name_ja']);
    }

    #[Test]
    public function deuxCategoriesPeuventAvoirLaMemeTraduction(): void
    {
        CategoryFactory::createOne(['name' => 'Catégorie A', 'nameEn' => 'Same']);

        $crawler = $this->client->request('GET', '/admin/categories/new');
        $formulaire = $crawler->filter('form[name="Category"]')->form();
        $formulaire['Category[name]'] = 'Catégorie B';
        $formulaire['Category[nameEn]'] = 'Same';
        $this->client->submit($formulaire);

        self::assertResponseRedirects('', null, 'Seul le nom français est unique.');
    }

    #[Test]
    public function leDetailDUneCommandeAfficheSaLangueEnLectureSeule(): void
    {
        $piano = ProductFactory::createOne(['name' => 'Grand queue', 'nameJa' => 'コンサートグランド']);
        $commande = OrderFactory::new(['locale' => Langue::Japonais])->avecLignes([[$piano, 1]])->payee()->create();

        $crawler = $this->client->request('GET', self::url('commandes', $commande->getId()));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('日本語', $crawler->filter('body')->text());
        self::assertStringContainsString('コンサートグランド', $crawler->filter('body')->text(), 'Lignes : snapshot dans la langue de la commande.');
        self::assertCount(0, $crawler->filter('[name$="[locale]"]'), 'Aucun champ de saisie de la langue.');
    }
}
