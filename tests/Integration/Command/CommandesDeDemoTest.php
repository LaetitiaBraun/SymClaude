<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Demo\CatalogueDeDemo;
use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Commandes `app:demo:installer` et `app:demo:reinitialiser-stock`. Les images générées par Vich dans
 * `public/uploads/products/` sont supprimées après chaque test (elles ne doivent pas polluer le dev).
 */
final class CommandesDeDemoTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /** @var list<string> */
    private array $images = [];

    protected function tearDown(): void
    {
        foreach ($this->images as $image) {
            @unlink(self::getContainer()->getParameter('kernel.project_dir').'/public/uploads/products/'.$image);
        }
        $this->images = [];
        parent::tearDown();
    }

    #[Test]
    public function l_installation_est_idempotente_et_ne_cree_aucun_compte(): void
    {
        $this->lancer('app:demo:installer');
        $this->lancer('app:demo:installer');

        $em = $this->entityManager();
        $em->clear();
        self::assertSame(2, $em->getRepository(Category::class)->count([]), 'Deux catégories.');
        self::assertSame(24, $em->getRepository(Product::class)->count([]), 'Vingt-quatre pianos après deux passages.');
        self::assertSame(0, $em->getRepository(User::class)->count([]), 'Aucun compte ne doit être créé.');
        self::assertSame(CatalogueDeDemo::CATEGORIE, $em->getRepository(Category::class)->findOneBy(['slug' => CatalogueDeDemo::CATEGORIE_SLUG])?->getName());

        foreach (CatalogueDeDemo::pianos() as $piano) {
            $produit = $em->find(Product::class, $piano->id());
            self::assertNotNull($produit, \sprintf('Le piano « %s » doit porter son identifiant déterministe.', $piano->nom));
            self::assertSame('7', $produit->getId()->toRfc4122()[14], 'UUIDv7 attendu.');
            self::assertSame($piano->prixEnCentimes, $produit->getPriceInCents());
            self::assertSame($piano->stock, $produit->getStock());
            self::assertSame($piano->actif, $produit->isActive());
            $image = $produit->getImageFilename();
            self::assertNotNull($image, 'Chaque piano reçoit une image générée.');
            $this->images[] = $image;
        }
    }

    #[Test]
    public function l_installation_traduit_les_pianos_et_complete_sans_ecraser(): void
    {
        $this->lancer('app:demo:installer');
        $em = $this->entityManager();
        $premier = CatalogueDeDemo::pianos()[0];
        $produit = $em->find(Product::class, $premier->id());
        self::assertSame($premier->nomEn, $produit->getNameEn());
        self::assertSame($premier->nomJa, $produit->getNameJa());
        self::assertStringContainsString('148', (string) $produit->getDescriptionJa());
        $this->images[] = (string) $produit->getImageFilename();
        foreach (CatalogueDeDemo::pianos() as $piano) {
            $this->images[] = (string) $em->find(Product::class, $piano->id())->getImageFilename();
        }

        // Installation antérieure à l'étape 14 : traduction vide complétée, traduction saisie conservée.
        $produit->setNameEn(null)->setNameJa('Saisi en back-office');
        $em->flush();
        $em->clear();

        $this->lancer('app:demo:installer');

        $em->clear();
        $relu = $em->find(Product::class, $premier->id());
        self::assertSame($premier->nomEn, $relu->getNameEn(), 'La traduction vide est complétée.');
        self::assertSame('Saisi en back-office', $relu->getNameJa(), 'Une traduction saisie n\'est jamais écrasée.');
    }

    #[Test]
    public function le_second_passage_n_ajoute_ni_piano_ni_image(): void
    {
        $this->lancer('app:demo:installer');
        $em = $this->entityManager();
        $avant = array_map(static fn (Product $p): ?string => $p->getImageFilename(), $em->getRepository(Product::class)->findAll());
        $this->images = array_values(array_filter($avant));

        $sortie = $this->lancer('app:demo:installer');
        $em->clear();
        $apres = array_map(static fn (Product $p): ?string => $p->getImageFilename(), $em->getRepository(Product::class)->findAll());

        self::assertEqualsCanonicalizing($avant, $apres, 'Aucune image supplémentaire au second passage.');
        self::assertStringContainsString('0 piano(s) créé(s), 24 déjà présent(s)', (string) preg_replace('/\\s+/', ' ', $sortie));
    }

    #[Test]
    public function la_remise_du_stock_ne_touche_que_les_pianos_de_demo(): void
    {
        $this->lancer('app:demo:installer');
        $em = $this->entityManager();
        $this->images = array_values(array_filter(array_map(static fn (Product $p): ?string => $p->getImageFilename(), $em->getRepository(Product::class)->findAll())));

        $autre = ProductFactory::createOne(['name' => 'Piano ajouté au back-office', 'stock' => 3]);
        $demo = CatalogueDeDemo::pianos()[3];
        $connexion = $em->getConnection();
        $connexion->executeStatement('UPDATE product SET stock = 0');

        $sortie = $this->lancer('app:demo:reinitialiser-stock');

        $em->clear();
        foreach (CatalogueDeDemo::pianos() as $piano) {
            self::assertSame($piano->stock, $em->find(Product::class, $piano->id())?->getStock(), \sprintf('Stock initial attendu pour « %s ».', $piano->nom));
        }
        self::assertSame($demo->stock, $em->find(Product::class, $demo->id())?->getStock());
        self::assertSame(0, $em->find(Product::class, $autre->getId())?->getStock(), 'Le piano du back-office n\'est pas touché.');
        // 24 pianos de démo, dont 4 à stock initial 0 (non modifiés par l'UPDATE).
        $attendu = \count(array_filter(CatalogueDeDemo::pianos(), static fn ($p): bool => $p->stock > 0));
        self::assertStringContainsString(\sprintf('%d ligne(s) modifiée(s)', $attendu), (string) preg_replace('/\\s+/', ' ', $sortie));
    }

    #[Test]
    public function le_catalogue_ne_contient_que_des_prix_en_entiers_positifs(): void
    {
        self::assertCount(24, CatalogueDeDemo::pianos());
        foreach (CatalogueDeDemo::pianos() as $piano) {
            self::assertGreaterThan(0, $piano->prixEnCentimes);
        }
    }

    private function lancer(string $nom): string
    {
        self::bootKernel();
        $testeur = new CommandTester((new Application(self::$kernel))->find($nom));
        self::assertSame(0, $testeur->execute([]), $testeur->getDisplay());

        return $testeur->getDisplay();
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
