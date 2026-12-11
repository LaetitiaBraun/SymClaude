<?php

declare(strict_types=1);

namespace App\Tests\Integration\Demo;

use App\Demo\CatalogueDeDemo;
use App\Demo\InstallateurDeDemo;
use App\Entity\Category;
use App\Entity\Product;
use App\Enum\FormeDePiano;
use App\Factory\CategoryFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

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
        self::assertSame(0, $resultat->categoriesCreees, 'La catégorie existante ne doit pas être recréée.');
        self::assertSame(1, $em->getRepository(Category::class)->count([]), 'Aucun doublon de catégorie.');
        $categorie = $em->getRepository(Category::class)->findAll()[0];
        self::assertSame('ancien-slug', $categorie->getSlug(), 'Le slug existant n\'est pas réécrit.');
        self::assertSame(\count(CatalogueDeDemo::pianos()), $em->getRepository(Product::class)->count(['category' => $categorie]), 'Les pianos sont rattachés à la catégorie retrouvée.');
    }

    #[Test]
    public function uneCategorieRetrouveeParSonSlugEstReutilisee(): void
    {
        CategoryFactory::createOne(['name' => 'Nom renommé en back-office', 'slug' => CatalogueDeDemo::CATEGORIE_SLUG]);

        $resultat = self::getContainer()->get(InstallateurDeDemo::class)->installer();

        $this->entityManager()->clear();
        self::assertSame(0, $resultat->categoriesCreees, 'Le slug prime sur le nom.');
        self::assertSame(1, $this->entityManager()->getRepository(Category::class)->count([]));
    }

    #[Test]
    public function uneInstallationViergeCreeLaCategorieAvecSonSlugEtSaForme(): void
    {
        $resultat = self::getContainer()->get(InstallateurDeDemo::class)->installer();

        $this->entityManager()->clear();
        self::assertSame(1, $resultat->categoriesCreees);
        $categorie = $this->entityManager()->getRepository(Category::class)->findOneBy(['slug' => CatalogueDeDemo::CATEGORIE_SLUG]);
        self::assertNotNull($categorie, 'La catégorie doit porter le slug de démo.');
        self::assertSame(FormeDePiano::Queue, $categorie->getForme());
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
}
