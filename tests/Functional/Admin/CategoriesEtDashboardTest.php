<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\CategoryCrudController;
use App\Controller\Admin\DashboardController;
use App\Entity\Category;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Catégories (suppression gardée, ADR 0007 § 7) et compteurs du tableau de bord (§ 1).
 */
#[CoversClass(CategoryCrudController::class)]
#[CoversClass(DashboardController::class)]
final class CategoriesEtDashboardTest extends WebTestCase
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

    /** Jeton de suppression lu sur l'index (formulaire de confirmation d'EasyAdmin). */
    private function supprimer(Category $categorie, ?string $jeton = null): void
    {
        if (null === $jeton) {
            $crawler = $this->client->request('GET', '/admin/categories');
            $jeton = (string) $crawler->filter('input[name="token"]')->first()->attr('value');
        }
        $this->client->request('POST', self::url('categories', $categorie->getId(), '/delete'), ['token' => $jeton]);
    }

    #[Test]
    public function supprimerUneCategorieVideReussit(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Catégorie vide']);

        $this->supprimer($categorie);

        self::assertResponseRedirects();
        self::assertFalse($this->existeCategorie($categorie), 'La catégorie vide doit être supprimée.');
    }

    #[Test]
    public function supprimerUneCategorieNonVideEstRefuseeAvecUnMessageVisible(): void
    {
        $categorie = CategoryFactory::createOne(['name' => 'Catégorie occupée']);
        ProductFactory::createMany(2, ['category' => $categorie]);

        $this->supprimer($categorie);

        self::assertResponseRedirects();
        self::assertTrue($this->existeCategorie($categorie), 'La catégorie non vide doit être conservée.');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'contient encore 2 piano(s)');
        self::assertSelectorTextContains('body', 'Catégorie occupée');
    }

    #[Test]
    public function uneSuppressionAvecUnJetonFauxNeSupprimeRien(): void
    {
        $categorie = CategoryFactory::createOne();

        $this->supprimer($categorie, 'faux-jeton');

        self::assertTrue($this->existeCategorie($categorie), 'Un jeton faux ne doit rien supprimer.');
    }

    #[Test]
    public function lesActionsDeSuppressionGroupeeNExistentPas(): void
    {
        $categorie = CategoryFactory::createOne();

        $this->client->request('POST', '/admin/categories/batch-delete', ['batchActionName' => 'delete', 'batchActionEntityIds' => [$categorie->getId()->toRfc4122()]]);

        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 403]);
        self::assertTrue($this->existeCategorie($categorie));
    }

    #[Test]
    public function creerUneCategorie(): void
    {
        $crawler = $this->client->request('GET', '/admin/categories/new');
        $formulaire = $crawler->filter('form[name="Category"]')->form();
        $formulaire['Category[name]'] = 'Pianos droits';

        $this->client->submit($formulaire);

        self::assertResponseRedirects();
        self::assertSame(1, $this->nombreDeCategories());
    }

    #[Test]
    public function leDashboardAfficheLesCompteurs(): void
    {
        $cliente = UserFactory::createOne();
        $piano = ProductFactory::createOne(['stock' => 9]);
        // 2 payées, 1 en attente, 1 expédiée, 1 annulée, 0 remboursée.
        OrderFactory::new()->avecLignes([[$piano, 1]])->payee()->many(2)->create(['user' => $cliente]);
        OrderFactory::new()->avecLignes([[$piano, 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        OrderFactory::new()->avecLignes([[$piano, 1]])->expediee()->create(['user' => $cliente]);
        OrderFactory::new()->avecLignes([[$piano, 1]])->annulee()->create(['user' => $cliente]);
        // 2 actifs en rupture ; un actif en stock ; un inactif en rupture (ne compte pas).
        ProductFactory::createOne(['stock' => 0, 'active' => true]);
        ProductFactory::createOne(['stock' => 0, 'active' => true]);
        ProductFactory::createOne(['stock' => 0, 'active' => false]);

        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $texte = preg_replace('/\s+/', ' ', $crawler->filter('.admin-tableau-de-bord')->text()) ?? '';
        self::assertStringContainsString('Payée : 2', $texte);
        self::assertStringContainsString('En attente de paiement : 1', $texte);
        self::assertStringContainsString('Expédiée : 1', $texte);
        self::assertStringContainsString('Annulée : 1', $texte);
        self::assertStringContainsString('Remboursée : 0', $texte);
        self::assertStringContainsString('en rupture de stock : 2', $texte);
    }
}
