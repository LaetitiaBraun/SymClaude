<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\CategoryCrudController;
use App\Enum\FormeDePiano;
use App\Factory\CategoryFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Forme et slug d'une catégorie en back-office (ADR 0011 § 9) : le slug est l'adresse du filtre, verrouillé en édition.
 */
#[CoversClass(CategoryCrudController::class)]
final class CategoriesFormeEtSlugTest extends WebTestCase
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

    /** Valeur du champ « Forme » pour un libellé (EasyAdmin numérote les choix d'énumération). */
    private function valeurDeForme(\Symfony\Component\DomCrawler\Crawler $crawler, FormeDePiano $forme): string
    {
        $options = $crawler->filter('select[name="Category[forme]"] option')->reduce(static fn ($o): bool => trim($o->text()) === $forme->libelle());
        self::assertCount(1, $options, 'Le libellé « '.$forme->libelle().' » doit être proposé.');

        return (string) $options->attr('value');
    }

    /** @return array<string, mixed>|false */
    private function ligne(string $nom): array|false
    {
        return self::connexionSql()->fetchAssociative('SELECT slug, forme FROM category WHERE name = :n', ['n' => $nom]);
    }

    #[Test]
    public function creerUneCategorieAvecFormeEtSlug(): void
    {
        $crawler = $this->client->request('GET', '/admin/categories/new');
        $formulaire = $crawler->filter('form[name="Category"]')->form();
        $formulaire['Category[name]'] = 'Pianos droits';
        $formulaire['Category[slug]'] = 'droits';
        $formulaire['Category[forme]'] = $this->valeurDeForme($crawler, FormeDePiano::Droit);

        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertSame(['slug' => 'droits', 'forme' => 'droit'], $this->ligne('Pianos droits'), 'Slug et forme saisis doivent être enregistrés.');
    }

    #[Test]
    public function leSlugVideEstCalculeDepuisLeNom(): void
    {
        $crawler = $this->client->request('GET', '/admin/categories/new');
        $formulaire = $crawler->filter('form[name="Category"]')->form();
        $formulaire['Category[name]'] = 'Pianos numériques';
        $formulaire['Category[forme]'] = $this->valeurDeForme($crawler, FormeDePiano::Queue);

        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertSame('pianos-numeriques', $this->ligne('Pianos numériques')['slug'] ?? null, 'Slug vide : calculé depuis le nom français.');
    }

    #[Test]
    public function leFormulaireProposeLesDeuxFormes(): void
    {
        $crawler = $this->client->request('GET', '/admin/categories/new');

        self::assertResponseIsSuccessful();
        $libelles = $crawler->filter('select[name="Category[forme]"] option')->each(static fn ($o): string => trim($o->text()));
        self::assertContains('Piano à queue', $libelles);
        self::assertContains('Piano droit', $libelles);
    }

    #[Test]
    public function unSlugEnDoubleEstRefuse(): void
    {
        CategoryFactory::createOne(['name' => 'Existante', 'slug' => 'pianos-droits']);

        $crawler = $this->client->request('GET', '/admin/categories/new');
        $formulaire = $crawler->filter('form[name="Category"]')->form();
        $formulaire['Category[name]'] = 'Autre nom';
        $formulaire['Category[slug]'] = 'pianos-droits';
        $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(422, 'Un slug déjà pris doit être refusé.');
        self::assertSelectorTextContains('body', 'Ce slug est déjà utilisé par une autre catégorie.');
        self::assertSame(1, $this->nombreDeCategories(), 'Aucune catégorie ne doit être créée.');
    }

    #[Test]
    public function unSlugMalFormeEstRefuse(): void
    {
        $crawler = $this->client->request('GET', '/admin/categories/new');
        $formulaire = $crawler->filter('form[name="Category"]')->form();
        $formulaire['Category[name]'] = 'Pianos droits';
        $formulaire['Category[slug]'] = 'Pianos Droits !';
        $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le slug ne contient que des minuscules, des chiffres et des tirets.');
        self::assertSame(0, $this->nombreDeCategories());
    }

    #[Test]
    public function leSlugEstDesactiveEnEdition(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Pianos droits', 'slug' => 'droits']);

        $crawler = $this->client->request('GET', self::url('categories', $categorie->getId(), '/edit'));

        self::assertResponseIsSuccessful();
        self::assertNotNull($crawler->filter('input[name="Category[slug]"]')->attr('disabled'), 'Le champ slug doit être désactivé.');
    }

    #[Test]
    public function leSlugNEstPasModifiableEnEditionMemeParRequeteForgee(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Pianos droits', 'slug' => 'droits', 'forme' => FormeDePiano::Queue]);

        $crawler = $this->client->request('GET', self::url('categories', $categorie->getId(), '/edit'));
        $formulaire = $crawler->filter('form[name="Category"]')->form();
        $formulaire['Category[name]'] = 'Verticaux';
        $formulaire['Category[forme]'] = $this->valeurDeForme($crawler, FormeDePiano::Droit);
        $valeurs = $formulaire->getPhpValues();
        $valeurs['Category']['slug'] = 'pirate';
        $this->client->request($formulaire->getMethod(), $formulaire->getUri(), $valeurs);

        self::assertResponseRedirects();
        self::assertSame(['slug' => 'droits', 'forme' => 'droit'], $this->ligne('Verticaux'), 'Le slug reste inchangé, la forme (corrigeable) change.');
    }

    #[Test]
    public function lIndexAfficheFormeEtSlug(): void
    {
        CategoryFactory::createOne(['name' => 'Pianos droits', 'slug' => 'pianos-droits', 'forme' => FormeDePiano::Droit]);

        $crawler = $this->client->request('GET', '/admin/categories');

        self::assertResponseIsSuccessful();
        $ligne = (string) preg_replace('/\s+/', ' ', $crawler->filter('tbody tr')->first()->text());
        self::assertStringContainsString('pianos-droits', $ligne);
        self::assertStringContainsString('Piano droit', $ligne);
    }

    #[Test]
    public function uneCategorieCreeeEstUneEntiteComplete(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'X', 'slug' => 'x']);

        self::assertSame(FormeDePiano::Queue, $categorie->getForme(), 'La factory laisse la forme par défaut.');
    }
}
