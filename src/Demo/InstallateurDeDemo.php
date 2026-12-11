<?php

declare(strict_types=1);

namespace App\Demo;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\FormeDePiano;
use App\Enum\Langue;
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
        $categorie = $this->categories->findOneBySlug(CatalogueDeDemo::CATEGORIE_SLUG)
            ?? $this->categories->findOneBy(['name' => CatalogueDeDemo::CATEGORIE]);
        $categoriesCreees = 0;
        if (null === $categorie) {
            $categorie = (new Category())
                ->setName(CatalogueDeDemo::CATEGORIE)
                ->setSlug(CatalogueDeDemo::CATEGORIE_SLUG)
                ->setForme(FormeDePiano::Queue);
            $this->entityManager->persist($categorie);
            $categoriesCreees = 1;
        }
        // Complète seulement les traductions vides (catégorie installée avant l'étape 14) : jamais d'écrasement.
        if (null === $categorie->getNameEn()) {
            $categorie->setNameEn(CatalogueDeDemo::categorie(Langue::Anglais));
        }
        if (null === $categorie->getNameJa()) {
            $categorie->setNameJa(CatalogueDeDemo::categorie(Langue::Japonais));
        }

        $pianosCrees = 0;
        $pianosIgnores = 0;
        foreach (CatalogueDeDemo::pianos() as $piano) {
            $existant = $this->entityManager->find(Product::class, $piano->id());
            if (null !== $existant) {
                $this->completerLesTraductions($existant, $piano);
                ++$pianosIgnores;
                continue;
            }

            $produit = (new Product())
                ->setName($piano->nom)
                ->setNameEn($piano->nom(Langue::Anglais))
                ->setNameJa($piano->nom(Langue::Japonais))
                ->setDescription($piano->description())
                ->setDescriptionEn($piano->description(Langue::Anglais))
                ->setDescriptionJa($piano->description(Langue::Japonais))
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
     * Un piano déjà installé n'est pas modifié, sauf pour renseigner les traductions encore vides (installation
     * antérieure à l'étape 14) : une traduction saisie en back-office n'est jamais écrasée.
     */
    private function completerLesTraductions(Product $produit, PianoDeDemo $piano): void
    {
        if (null === $produit->getNameEn()) {
            $produit->setNameEn($piano->nom(Langue::Anglais));
        }
        if (null === $produit->getNameJa()) {
            $produit->setNameJa($piano->nom(Langue::Japonais));
        }
        if (null === $produit->getDescriptionEn()) {
            $produit->setDescriptionEn($piano->description(Langue::Anglais));
        }
        if (null === $produit->getDescriptionJa()) {
            $produit->setDescriptionJa($piano->description(Langue::Japonais));
        }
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
