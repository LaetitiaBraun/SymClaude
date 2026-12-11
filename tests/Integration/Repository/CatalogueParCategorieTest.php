<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(ProductRepository::class)]
#[CoversClass(CategoryRepository::class)]
final class CatalogueParCategorieTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function produits(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    private function categories(): CategoryRepository
    {
        return self::getContainer()->get(CategoryRepository::class);
    }

    #[Test]
    public function leFiltreExclutLesInactifsEtLesAutresCategories(): void
    {
        $queue = CategoryFactory::createOne(['name' => 'Queue', 'slug' => 'queue']);
        $droit = CategoryFactory::createOne(['name' => 'Droit', 'slug' => 'droit']);
        ProductFactory::createOne(['name' => 'Queue actif', 'category' => $queue]);
        ProductFactory::createOne(['name' => 'Queue inactif', 'category' => $queue, 'active' => false]);
        ProductFactory::createOne(['name' => 'Droit actif', 'category' => $droit]);

        $noms = array_map(static fn ($p): string => $p->getName(), iterator_to_array($this->produits()->findActivePaginated(1, 12, $queue)));

        self::assertSame(['Queue actif'], $noms, 'Seul le piano actif de la catégorie demandée doit sortir.');
    }

    #[Test]
    public function sansCategorieToutesLesCategoriesSontListees(): void
    {
        ProductFactory::createOne(['category' => CategoryFactory::createOne()]);
        ProductFactory::createOne(['category' => CategoryFactory::createOne()]);

        self::assertCount(2, $this->produits()->findActivePaginated(1, 12), 'Sans filtre, les deux catégories sont listées.');
    }

    #[Test]
    public function leCompteEtLaPaginationPortentSurLEnsembleFiltre(): void
    {
        $queue = CategoryFactory::createOne();
        $autre = CategoryFactory::createOne();
        ProductFactory::createMany(5, ['category' => $queue]);
        ProductFactory::createMany(4, ['category' => $autre]);

        $page1 = $this->produits()->findActivePaginated(1, 2, $queue);
        $page3 = $this->produits()->findActivePaginated(3, 2, $queue);

        self::assertCount(5, $page1, 'Le compte total porte sur la catégorie seule (pas 9).');
        self::assertCount(2, iterator_to_array($page1));
        self::assertCount(1, iterator_to_array($page3), 'La dernière page contient le reste (5 = 2 + 2 + 1).');
    }

    #[Test]
    public function leFiltreGardeLeTriParNom(): void
    {
        $categorie = CategoryFactory::createOne();
        foreach (['Cérès', 'Alpha', 'Bellevue'] as $nom) {
            ProductFactory::createOne(['name' => $nom, 'category' => $categorie]);
        }

        $noms = array_map(static fn ($p): string => $p->getName(), iterator_to_array($this->produits()->findActivePaginated(1, 12, $categorie)));

        self::assertSame(['Alpha', 'Bellevue', 'Cérès'], $noms);
    }

    #[Test]
    public function findOneBySlugRetrouveLaCategorie(): void
    {
        $categorie = CategoryFactory::createOne(['slug' => 'pianos-droits']);

        $trouvee = $this->categories()->findOneBySlug('pianos-droits');

        self::assertNotNull($trouvee);
        self::assertTrue($categorie->getId()->equals($trouvee->getId()));
        self::assertNull($this->categories()->findOneBySlug('inconnu'), 'Un slug inconnu ne renvoie rien.');
    }

    #[Test]
    public function lesCategoriesVidesOuSansPianoActifSontExclues(): void
    {
        CategoryFactory::createOne(['name' => 'Vide', 'slug' => 'vide']);
        $seulementInactifs = CategoryFactory::createOne(['name' => 'Inactifs', 'slug' => 'inactifs']);
        ProductFactory::createOne(['category' => $seulementInactifs, 'active' => false]);
        $avecActif = CategoryFactory::createOne(['name' => 'Avec actif', 'slug' => 'avec-actif']);
        ProductFactory::createOne(['category' => $avecActif]);

        $noms = array_map(static fn ($c): string => $c->getName(), $this->categories()->findAvecPianosActifs());

        self::assertSame(['Avec actif'], $noms, 'Ni la catégorie vide, ni celle qui n\'a que des inactifs.');
    }

    #[Test]
    public function uneCategorieAvecPlusieursPianosActifsNEstListeQuUneFois(): void
    {
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(3, ['category' => $categorie]);

        self::assertCount(1, $this->categories()->findAvecPianosActifs(), 'Pas de doublon dû à la jointure.');
    }

    #[Test]
    public function lesCategoriesSontTrieesParNomFrancais(): void
    {
        foreach (['Pianos queue', 'Accessoires', 'Pianos droits'] as $i => $nom) {
            ProductFactory::createOne(['category' => CategoryFactory::createOne(['name' => $nom, 'slug' => 'c-'.$i, 'nameEn' => 'Z'.(3 - $i)])]);
        }

        $noms = array_map(static fn ($c): string => $c->getName(), $this->categories()->findAvecPianosActifs());

        self::assertSame(['Accessoires', 'Pianos droits', 'Pianos queue'], $noms, 'Tri par nom français, quelle que soit la langue.');
    }
}
