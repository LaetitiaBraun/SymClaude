<?php

declare(strict_types=1);

namespace App\Tests\Integration\Demo;

use App\Demo\CatalogueDeDemo;
use App\Demo\InstallateurDeDemo;
use App\Entity\Category;
use App\Entity\Product;
use App\Enum\FormeDePiano;
use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\force;

/**
 * Recherche de la catégorie de démo par slug puis par nom (installation antérieure à l'ADR 0011).
 * Les images générées par Vich sont supprimées après chaque test.
 */
#[CoversClass(InstallateurDeDemo::class)]
final class InstallateurDeDemoCategorieTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    protected function tearDown(): void
    {
        $em = $this->entityManager();
        foreach ($em->getRepository(Product::class)->findAll() as $produit) {
            if (null !== $produit->getImageFilename()) {
                @unlink(self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products/'.$produit->getImageFilename());
            }
        }
        parent::tearDown();
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    #[Test]
    public function uneCategorieExistanteSansLeSlugDeDemoEstRetrouveeParSonNom(): void
    {
        // Catégorie d'avant l'ADR 0011 : même nom, slug quelconque posé par la migration.
        CategoryFactory::createOne(['name' => CatalogueDeDemo::CATEGORIE, 'slug' => 'ancien-slug']);

        $resultat = self::getContainer()->get(InstallateurDeDemo::class)->installer();

        $em = $this->entityManager();
        $em->clear();
        self::assertSame(1, $resultat->categoriesCreees, 'Seule la catégorie des pianos droits est créée.');
        self::assertSame(2, $em->getRepository(Category::class)->count([]), 'Aucun doublon de catégorie.');
        $categorie = $em->getRepository(Category::class)->findOneBy(['name' => CatalogueDeDemo::CATEGORIE]);
        self::assertSame('ancien-slug', $categorie?->getSlug(), 'Le slug existant n\'est pas réécrit.');
        self::assertSame(12, $em->getRepository(Product::class)->count(['category' => $categorie]), 'Les pianos à queue sont rattachés à la catégorie retrouvée.');
    }

    #[Test]
    public function uneCategorieRetrouveeParSonSlugEstReutilisee(): void
    {
        CategoryFactory::createOne(['name' => 'Nom renommé en back-office', 'slug' => CatalogueDeDemo::CATEGORIE_SLUG]);

        $resultat = self::getContainer()->get(InstallateurDeDemo::class)->installer();

        $this->entityManager()->clear();
        self::assertSame(1, $resultat->categoriesCreees, 'Le slug prime sur le nom : seule la catégorie des pianos droits est créée.');
        self::assertSame(2, $this->entityManager()->getRepository(Category::class)->count([]));
    }

    #[Test]
    public function uneInstallationViergeCreeLaCategorieAvecSonSlugEtSaForme(): void
    {
        $resultat = self::getContainer()->get(InstallateurDeDemo::class)->installer();

        $this->entityManager()->clear();
        self::assertSame(2, $resultat->categoriesCreees);
        $categorie = $this->entityManager()->getRepository(Category::class)->findOneBy(['slug' => CatalogueDeDemo::CATEGORIE_SLUG]);
        self::assertNotNull($categorie, 'La catégorie doit porter le slug de démo.');
        self::assertSame(FormeDePiano::Queue, $categorie->getForme());
        $droits = $this->entityManager()->getRepository(Category::class)->findOneBy(['slug' => CatalogueDeDemo::CATEGORIE_DROITS_SLUG]);
        self::assertSame(FormeDePiano::Droit, $droits?->getForme());
    }

    #[Test]
    public function uneSecondeInstallationNeDupliqueRien(): void
    {
        $installateur = self::getContainer()->get(InstallateurDeDemo::class);
        $installateur->installer();

        $resultat = $installateur->installer();

        self::assertSame(0, $resultat->categoriesCreees);
        self::assertSame(0, $resultat->pianosCrees);
        self::assertSame(\count(CatalogueDeDemo::pianos()), $resultat->pianosIgnores);
    }

    #[Test]
    public function uneBaseAvecLesPianosAQueueRecoitSeulementLaCategorieEtLesPianosDroits(): void
    {
        // État d'avant l'étape 15 : catégorie à queue et 12 pianos à queue (sans image : aucun dessin coûteux).
        $queue = CategoryFactory::createOne(['name' => CatalogueDeDemo::CATEGORIE, 'slug' => CatalogueDeDemo::CATEGORIE_SLUG, 'nameEn' => 'Mon nom', 'nameJa' => 'Mon nom']);
        foreach (\array_slice(CatalogueDeDemo::pianos(), 0, 12) as $piano) {
            ProductFactory::createOne([
                'id' => force($piano->id()),
                'name' => $piano->nom,
                'nameEn' => 'Nom saisi',
                'nameJa' => 'Nom saisi',
                'description' => 'Description saisie',
                'descriptionEn' => 'Description saisie',
                'descriptionJa' => 'Description saisie',
                'priceInCents' => 123_400,
                'stock' => 9,
                'category' => $queue,
            ]);
        }
        $installateur = self::getContainer()->get(InstallateurDeDemo::class);

        $resultat = $installateur->installer();

        $em = $this->entityManager();
        $em->clear();
        self::assertSame(1, $resultat->categoriesCreees, 'Seule la catégorie des pianos droits est créée.');
        self::assertSame(12, $resultat->pianosCrees, 'Les 12 pianos droits sont créés.');
        self::assertSame(12, $resultat->pianosIgnores, 'Les 12 pianos à queue existants sont ignorés.');
        foreach (\array_slice(CatalogueDeDemo::pianos(), 0, 12) as $piano) {
            $produit = $em->find(Product::class, $piano->id());
            self::assertNotNull($produit, 'Piano existant conservé : '.$piano->nom);
            self::assertSame(123_400, $produit->getPriceInCents(), 'Prix existant inchangé : '.$piano->nom);
            self::assertSame(9, $produit->getStock(), 'Stock existant inchangé : '.$piano->nom);
            self::assertSame('Description saisie', $produit->getDescription());
            self::assertSame('Nom saisi', $produit->getNameEn());
            self::assertNull($produit->getImageFilename(), 'Aucune image n\'est générée pour un piano existant.');
        }
        $droits = $em->getRepository(Category::class)->findOneBy(['slug' => CatalogueDeDemo::CATEGORIE_DROITS_SLUG]);
        self::assertSame(12, $em->getRepository(Product::class)->count(['category' => $droits]), 'Les pianos droits sont dans « pianos-droits ».');
        self::assertSame('Mon nom', $em->find(Category::class, $queue->getId())?->getNameEn(), 'Traduction de catégorie existante non écrasée.');

        $seconde = $installateur->installer();
        self::assertSame(0, $seconde->categoriesCreees, 'La seconde exécution ne crée aucune catégorie.');
        self::assertSame(0, $seconde->pianosCrees, 'La seconde exécution ne crée aucun piano.');
        self::assertSame(24, $seconde->pianosIgnores);
    }
}
