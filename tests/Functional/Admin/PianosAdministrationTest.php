<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\ProductCrudController;
use App\Entity\Category;
use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Pianos du back-office : création (prix en euros, stock initial), édition sans stock, images, ajustement du stock.
 */
#[CoversClass(ProductCrudController::class)]
final class PianosAdministrationTest extends WebTestCase
{
    use AideAdministration;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    /** @var list<string> fichiers temporaires à supprimer */
    private array $temporaires = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->connecterAdministrateur($this->client);
    }

    #[After]
    protected function nettoyerLesImages(): void
    {
        (new Filesystem())->remove($this->temporaires);
        // Images déposées par Vich pendant les tests de création réussie.
        foreach (self::connexionSql()->fetchFirstColumn('SELECT image_filename FROM product WHERE image_filename IS NOT NULL') as $nom) {
            if (str_starts_with((string) $nom, 'test-admin-')) {
                (new Filesystem())->remove(\dirname(__DIR__, 3).'/public/uploads/products/'.$nom);
            }
        }
    }

    /** Génère une image avec GD (fichier temporaire supprimé en fin de test). */
    private function image(int $largeur, int $hauteur, string $format = 'png'): string
    {
        $chemin = sys_get_temp_dir().'/test-admin-'.bin2hex(random_bytes(5)).'.'.$format;
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 60, 40));
        match ($format) {
            'png' => imagepng($image, $chemin),
            'gif' => imagegif($image, $chemin),
            default => imagejpeg($image, $chemin),
        };
        $this->temporaires[] = $chemin;

        return $chemin;
    }

    private function formulaireDeCreation(): Form
    {
        $crawler = $this->client->request('GET', '/admin/pianos/new');
        self::assertResponseIsSuccessful();

        return $crawler->filter('form[name="Product"]')->form();
    }

    private function remplir(Form $formulaire, Category $categorie, string $nom, string $prix, int $stock): void
    {
        $formulaire['Product[name]'] = $nom;
        $formulaire['Product[category]'] = (string) $categorie->getId()->toRfc4122();
        $formulaire['Product[priceInCents]'] = $prix;
        $formulaire['Product[stock]'] = (string) $stock;
        $formulaire['Product[description]'] = 'Description de test.';
    }

    /** @return array{int, int}|null [prix, stock] du piano portant ce nom */
    private function ligne(string $nom): ?array
    {
        $ligne = self::connexionSql()->fetchAssociative('SELECT price_in_cents, stock FROM product WHERE name = :n', ['n' => $nom]);

        return false === $ligne ? null : [(int) $ligne['price_in_cents'], (int) $ligne['stock']];
    }

    /** @return iterable<string, array{string, int}> */
    public static function prixSaisis(): iterable
    {
        yield 'espace ordinaire' => ['16 500,50', 1_650_050];
        yield 'espace insécable' => ["16\u{00A0}500,50", 1_650_050];
        yield 'espace fine insécable' => ["16\u{202F}500,50", 1_650_050];
        yield 'point' => ['16500.5', 1_650_050];
        yield 'entier' => ['16500', 1_650_000];
    }

    #[Test]
    #[DataProvider('prixSaisis')]
    public function laCreationConvertitLePrixEnCentimesEtPoseLeStockInitial(string $saisie, int $centimes): void
    {
        $categorie = CategoryFactory::createOne();
        $formulaire = $this->formulaireDeCreation();
        $this->remplir($formulaire, $categorie, 'Piano créé en test', $saisie, 3);

        $this->client->submit($formulaire);

        self::assertResponseRedirects(null, null, 'La création valide doit rediriger.');
        self::assertSame([$centimes, 3], $this->ligne('Piano créé en test'), 'Prix en centimes et stock initial attendus.');
    }

    #[Test]
    public function unPrixInvalideAfficheUneErreurEtNeCreeRien(): void
    {
        $categorie = CategoryFactory::createOne();
        $formulaire = $this->formulaireDeCreation();
        $this->remplir($formulaire, $categorie, 'Piano prix invalide', '12,345', 1);

        $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Saisissez un prix en euros');
        self::assertNull($this->ligne('Piano prix invalide'));
    }

    #[Test]
    public function unPrixVideAfficheUneErreurEtNeCreeRien(): void
    {
        $categorie = CategoryFactory::createOne();
        $formulaire = $this->formulaireDeCreation();
        $this->remplir($formulaire, $categorie, 'Piano sans prix', '', 1);

        $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le prix est obligatoire');
        self::assertNull($this->ligne('Piano sans prix'));
    }

    #[Test]
    public function unStockInitialVideCreeLePianoAvecUnStockNul(): void
    {
        $categorie = CategoryFactory::createOne();
        $formulaire = $this->formulaireDeCreation();
        $this->remplir($formulaire, $categorie, 'Piano sans stock saisi', '1000', 1);
        $formulaire['Product[stock]'] = '';

        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertSame([100_000, 0], $this->ligne('Piano sans stock saisi'));
    }

    #[Test]
    public function unStockInitialNegatifOuTropGrandEstRefuse(): void
    {
        $categorie = CategoryFactory::createOne();
        foreach ([-1, 10_001] as $stock) {
            $formulaire = $this->formulaireDeCreation();
            $this->remplir($formulaire, $categorie, 'Piano stock '.$stock, '1000', $stock);
            $this->client->submit($formulaire);

            self::assertResponseStatusCodeSame(422, 'Stock initial '.$stock.' refusé.');
            self::assertNull($this->ligne('Piano stock '.$stock));
        }
    }

    #[Test]
    public function lEditionNeProposePasLeStockEtNeLeModifiePas(): void
    {
        $piano = ProductFactory::createOne(['stock' => 4, 'name' => 'Piano à éditer']);

        $crawler = $this->client->request('GET', self::url('pianos', $piano->getId(), '/edit'));
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="Product[stock]"]'), 'Le stock ne doit pas figurer dans le formulaire d\'édition.');

        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $formulaire['Product[name]'] = 'Piano renommé';
        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertSame('Piano renommé', self::connexionSql()->fetchOne('SELECT name FROM product WHERE id = :id', ['id' => $piano->getId()->toBinary()]));
        self::assertSame(4, $this->stockDe($piano));
    }

    #[Test]
    public function unChampStockForgeDansLePostDEditionEstIgnore(): void
    {
        $piano = ProductFactory::createOne(['stock' => 4]);
        $crawler = $this->client->request('GET', self::url('pianos', $piano->getId(), '/edit'));
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['Product']['stock'] = '999';
        $valeurs['Product']['name'] = 'Piano avec stock forgé';

        $this->client->request('POST', $formulaire->getUri(), $valeurs, $formulaire->getPhpFiles());

        self::assertSame(4, $this->stockDe($piano), 'Un stock forgé ne doit jamais être écrit.');
    }

    #[Test]
    public function unDecrementConcurrentPendantLEditionNEstPasEcrase(): void
    {
        $piano = ProductFactory::createOne(['stock' => 5]);
        $crawler = $this->client->request('GET', self::url('pianos', $piano->getId(), '/edit'));
        $formulaire = $crawler->filter('form[name="Product"]')->form();
        // Une vente a lieu entre l'affichage du formulaire et son envoi.
        self::connexionSql()->executeStatement('UPDATE product SET stock = stock - 2 WHERE id = :id', ['id' => $piano->getId()->toBinary()]);

        $formulaire['Product[name]'] = 'Renommé pendant une vente';
        $this->client->submit($formulaire);

        self::assertSame(3, $this->stockDe($piano), 'Le décrément concurrent doit survivre à l\'édition.');
    }

    #[Test]
    public function iIlNyAPasDeRouteNiDeBoutonDeSuppressionDePiano(): void
    {
        $piano = ProductFactory::createOne();

        $crawler = $this->client->request('GET', self::url('pianos', $piano->getId()));
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.action-delete, a[href*="delete"]'), 'Aucun bouton de suppression.');

        $this->client->request('POST', self::url('pianos', $piano->getId(), '/delete'));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/pianos/batch-delete', ['batchActionName' => 'delete', 'batchActionEntityIds' => [$piano->getId()->toRfc4122()]]);
        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 403], 'La suppression groupée ne doit pas aboutir.');
        self::assertNotFalse(self::connexionSql()->fetchOne('SELECT id FROM product WHERE id = :id', ['id' => $piano->getId()->toBinary()]));
    }

    /** @return iterable<string, array{int, int, string}> */
    public static function imagesInvalides(): iterable
    {
        yield 'trop petite' => [200, 150, 'png'];
        yield 'largeur insuffisante' => [399, 400, 'png'];
        yield 'trop large' => [4001, 400, 'png'];
        yield 'trop haute' => [400, 4001, 'png'];
        yield 'mauvais type (gif)' => [800, 600, 'gif'];
    }

    #[Test]
    #[DataProvider('imagesInvalides')]
    public function uneImageInvalideDonneUneErreurDeFormulaire(int $largeur, int $hauteur, string $format): void
    {
        $categorie = CategoryFactory::createOne();
        $formulaire = $this->formulaireDeCreation();
        $this->remplir($formulaire, $categorie, 'Piano image invalide', '1000', 1);
        $champImage = $formulaire['Product[imageFile][file]'];
        self::assertInstanceOf(FileFormField::class, $champImage);
        $champImage->upload($this->image($largeur, $hauteur, $format));

        $this->client->submit($formulaire);

        self::assertResponseStatusCodeSame(422, 'Une image invalide doit être refusée par le formulaire.');
        self::assertNull($this->ligne('Piano image invalide'));
    }

    #[Test]
    public function uneImageValideEstAcceptee(): void
    {
        $categorie = CategoryFactory::createOne();
        $formulaire = $this->formulaireDeCreation();
        $this->remplir($formulaire, $categorie, 'Piano image valide', '1000', 1);
        $champImage = $formulaire['Product[imageFile][file]'];
        self::assertInstanceOf(FileFormField::class, $champImage);
        $champImage->upload($this->image(800, 600, 'png'));

        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertNotNull($this->ligne('Piano image valide'));
        self::assertNotNull(self::connexionSql()->fetchOne('SELECT image_filename FROM product WHERE name = :n', ['n' => 'Piano image valide']));
    }

    // --- Ajustement du stock ---

    private function ajuster(Product $piano, int|string $variation, ?string $jeton = null): Crawler
    {
        $url = self::url('pianos', $piano->getId(), '/ajuster-stock');
        $crawler = $this->client->request('GET', $url);
        $formulaire = $crawler->filter('form')->reduce(static fn (Crawler $f): bool => $f->filter('input[name$="[delta]"]')->count() > 0)->form();
        $formulaire['ajustement_stock[delta]'] = (string) $variation;
        if (null !== $jeton) {
            $formulaire['ajustement_stock[_token]'] = $jeton;
        }

        return $this->client->submit($formulaire);
    }

    #[Test]
    public function ajusterLeStockDePlusTrois(): void
    {
        $piano = ProductFactory::createOne(['stock' => 4, 'name' => 'Piano ajusté']);

        $this->ajuster($piano, 3);

        self::assertResponseRedirects(self::url('pianos', $piano->getId()), 303);
        self::assertSame(7, $this->stockDe($piano));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'nouveau stock 7');
    }

    #[Test]
    public function uneVariationRetirantDuStockEstAppliquee(): void
    {
        $piano = ProductFactory::createOne(['stock' => 4]);

        $this->ajuster($piano, -4);

        self::assertSame(0, $this->stockDe($piano));
    }

    #[Test]
    public function uneVariationRendantLeStockNegatifEstRefusee(): void
    {
        $piano = ProductFactory::createOne(['stock' => 2]);

        $this->ajuster($piano, -3);

        self::assertResponseRedirects(null, 303);
        self::assertSame(2, $this->stockDe($piano));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Ajustement refusé');
    }

    #[Test]
    public function uneVariationNulleOuIncorrecteEstRefusee(): void
    {
        $piano = ProductFactory::createOne(['stock' => 2]);

        foreach ([0, 10_001, -10_001, 'abc'] as $variation) {
            $this->ajuster($piano, $variation);
            self::assertResponseStatusCodeSame(422, 'Variation « '.$variation.' » refusée.');
        }
        self::assertSame(2, $this->stockDe($piano));
    }

    #[Test]
    public function unJetonDAjustementFauxVideOuAbsentEstRefuse(): void
    {
        $piano = ProductFactory::createOne(['stock' => 2]);

        $this->ajuster($piano, 3, 'faux-jeton');
        self::assertResponseStatusCodeSame(422);
        $this->ajuster($piano, 3, '');
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', self::url('pianos', $piano->getId(), '/ajuster-stock'), ['ajustement_stock' => ['delta' => '3']]);
        self::assertResponseStatusCodeSame(422);

        self::assertSame(2, $this->stockDe($piano), 'Rien ne doit changer.');
    }

    #[Test]
    public function unJetonDUnAutrePianoEstRefuse(): void
    {
        $cible = ProductFactory::createOne(['stock' => 2]);
        $autre = ProductFactory::createOne(['stock' => 2]);
        $crawler = $this->client->request('GET', self::url('pianos', $autre->getId(), '/ajuster-stock'));
        $jeton = (string) $crawler->filter('input[name="ajustement_stock[_token]"]')->attr('value');

        $this->ajuster($cible, 3, $jeton);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(2, $this->stockDe($cible));
        self::assertSame(2, $this->stockDe($autre));
    }

    #[Test]
    public function lIndexAfficheLeStock(): void
    {
        ProductFactory::createOne(['stock' => 42, 'name' => 'Piano au stock visible']);

        $this->client->request('GET', '/admin/pianos');

        self::assertSelectorTextContains('body', 'Piano au stock visible');
        self::assertSelectorTextContains('body', '42');
    }
}
