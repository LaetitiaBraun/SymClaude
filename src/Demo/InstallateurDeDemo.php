<?php

declare(strict_types=1);

namespace App\Demo;

use App\Entity\Category;
use App\Entity\Product;
use App\Repository\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Installe le catalogue de démo (catégorie et pianos avec leurs images), sans aucun compte ni commande.
 * Idempotent : les identifiants sont déterministes, un piano déjà présent est ignoré.
 * Utilisable dans tous les environnements (aucune dépendance à Foundry ni aux fixtures).
 */
class InstallateurDeDemo
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CategoryRepository $categories,
        private readonly ProductImageGenerator $imageGenerator,
    ) {
    }

    public function installer(): ResultatInstallationDeDemo
    {
        $categorie = $this->categories->findOneBy(['name' => CatalogueDeDemo::CATEGORIE]);
        $categoriesCreees = 0;
        if (null === $categorie) {
            $categorie = (new Category())->setName(CatalogueDeDemo::CATEGORIE);
            $this->entityManager->persist($categorie);
            $categoriesCreees = 1;
        }

        $pianosCrees = 0;
        $pianosIgnores = 0;
        foreach (CatalogueDeDemo::pianos() as $piano) {
            if (null !== $this->entityManager->find(Product::class, $piano->id())) {
                ++$pianosIgnores;
                continue;
            }

            $produit = (new Product())
                ->setName($piano->nom)
                ->setDescription($piano->description())
                ->setPriceInCents($piano->prixEnCentimes)
                ->setStock($piano->stock)
                ->setActive($piano->actif)
                ->setCategory($categorie)
                // Vich copie ce fichier temporaire dans public/uploads/products/ au flush.
                ->setImageFile($this->imageGenerator->generate($piano->longueurCm, $piano->finition));
            $this->forcerIdentifiant($produit, $piano);
            $this->entityManager->persist($produit);
            ++$pianosCrees;
        }

        $this->entityManager->flush();

        return new ResultatInstallationDeDemo($categoriesCreees, $pianosCrees, $pianosIgnores);
    }

    /**
     * L'identifiant d'une entité est immuable par encapsulation (aucun setter, ADR 0001) : seules les données
     * de démo reçoivent un UUIDv7 déterministe, affecté par réflexion (comme `force()` de Foundry en fixtures).
     */
    private function forcerIdentifiant(Product $produit, PianoDeDemo $piano): void
    {
        (new \ReflectionProperty(Product::class, 'id'))->setValue($produit, $piano->id());
    }
}
