<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\ResetPasswordRequest;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression (ADR 0005) : `EntityManager::refresh()` doit fonctionner sur toutes les entités.
 * Une propriété `readonly` portant un objet ou une association fait échouer le rafraîchissement
 * (« Attempting to change readonly property »).
 */
final class RafraichissementDesEntitesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    private function creerUtilisateur(): User
    {
        $user = new User();
        $user->setEmail('refresh-'.bin2hex(random_bytes(4)).'@example.test');
        $user->setPassword('hash-factice');
        $this->em->persist($user);

        return $user;
    }

    private function creerCategorie(): Category
    {
        $categorie = new Category();
        $categorie->setName('Pianos à queue');
        $this->em->persist($categorie);

        return $categorie;
    }

    private function creerProduit(Category $categorie): Product
    {
        $produit = new Product();
        $produit->setName('Piano de test');
        $produit->setPriceInCents(1_500_000);
        $produit->setStock(2);
        $produit->setCategory($categorie);
        $this->em->persist($produit);

        return $produit;
    }

    #[Test]
    public function lesSixEntitesSeRafraichissentSansChangerDeValeurs(): void
    {
        $user = $this->creerUtilisateur();
        $categorie = $this->creerCategorie();
        $produit = $this->creerProduit($categorie);
        $commande = new Order($user);
        $ligne = $commande->addItem($produit, 3);
        $demande = new ResetPasswordRequest($user, new \DateTimeImmutable('+1 hour'), 'selecteur-test-02', 'jeton-hache');
        $this->em->persist($commande);
        $this->em->persist($demande);
        $this->em->flush();

        $creeUser = $user->getCreatedAt()->getTimestamp();
        $creeProduit = $produit->getCreatedAt()->getTimestamp();
        $creeCommande = $commande->getCreatedAt()->getTimestamp();

        foreach ([$user, $categorie, $produit, $commande, $ligne, $demande] as $entite) {
            $this->em->refresh($entite);
        }

        self::assertSame($creeUser, $user->getCreatedAt()->getTimestamp());
        self::assertSame($creeProduit, $produit->getCreatedAt()->getTimestamp());
        self::assertSame($creeCommande, $commande->getCreatedAt()->getTimestamp());
        self::assertSame($user, $commande->getUser());
        self::assertSame($commande, $ligne->getOrder());
        self::assertSame($produit, $ligne->getProduct());
        self::assertSame($user, $demande->getUser());
        self::assertSame($categorie, $produit->getCategory());
        self::assertSame('Piano de test', $ligne->getProductName());
        self::assertSame(3, $ligne->getQuantity());
    }

    #[Test]
    public function uneLigneGardeSonSnapshotQuandLeProduitEstSupprime(): void
    {
        $user = $this->creerUtilisateur();
        $produit = $this->creerProduit($this->creerCategorie());
        $commande = new Order($user);
        $ligne = $commande->addItem($produit, 2);
        $this->em->persist($commande);
        $this->em->flush();

        $nom = $ligne->getProductName();
        $image = $ligne->getProductImage();
        $prix = $ligne->getUnitPriceInCents();
        $quantite = $ligne->getQuantity();

        $this->em->remove($produit);
        $this->em->flush();
        $this->em->refresh($ligne);

        self::assertNull($ligne->getProduct());
        self::assertSame($nom, $ligne->getProductName());
        self::assertSame($image, $ligne->getProductImage());
        self::assertSame($prix, $ligne->getUnitPriceInCents());
        self::assertSame($quantite, $ligne->getQuantity());
    }
}
