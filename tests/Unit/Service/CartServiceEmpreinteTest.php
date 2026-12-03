<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CartService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Empreinte du panier (ADR 0006) : le dépôt est simulé, la session est une vraie Session en mémoire.
 */
#[CoversClass(CartService::class)]
final class CartServiceEmpreinteTest extends TestCase
{
    private function produit(int $prix, int $stock = 10): Product
    {
        return (new Product())->setName('Piano '.bin2hex(random_bytes(3)))->setPriceInCents($prix)->setStock($stock)->setActive(true);
    }

    /**
     * @param list<Product>      $produits produits connus du dépôt
     * @param array<string, int> $contenu  contenu brut de la session
     */
    private function panier(array $produits, array $contenu): CartService
    {
        $depot = $this->createStub(ProductRepository::class);
        $depot->method('findActiveByIds')->willReturn($produits);

        $session = new Session(new MockArraySessionStorage());
        $session->set('panier', $contenu);
        $requete = new Request();
        $requete->setSession($session);
        $requete->cookies->set($session->getName(), 'abc');
        $pile = new RequestStack();
        $pile->push($requete);

        return new CartService($pile, $depot);
    }

    #[Test]
    public function lEmpreinteEstUnSha256Hexadecimal(): void
    {
        $a = $this->produit(100);
        $panier = $this->panier([$a], [$a->getId()->toRfc4122() => 1]);

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $panier->getEmpreinte(), 'SHA-256 hexadécimal attendu.');
    }

    #[Test]
    public function lEmpreinteNeDependPasDeLOrdreDAjout(): void
    {
        $a = $this->produit(100);
        $b = $this->produit(250);
        $idA = $a->getId()->toRfc4122();
        $idB = $b->getId()->toRfc4122();

        $premier = $this->panier([$a, $b], [$idA => 1, $idB => 2]);
        $second = $this->panier([$b, $a], [$idB => 2, $idA => 1]);

        self::assertSame($premier->getEmpreinte(), $second->getEmpreinte(), "Le tri par uuid doit rendre l'empreinte indépendante de l'ordre.");
    }

    #[Test]
    public function lEmpreinteChangeQuandLaQuantiteChange(): void
    {
        $a = $this->produit(100);
        $id = $a->getId()->toRfc4122();

        self::assertNotSame(
            $this->panier([$a], [$id => 1])->getEmpreinte(),
            $this->panier([$a], [$id => 2])->getEmpreinte(),
            "Une quantité différente doit changer l'empreinte.",
        );
    }

    #[Test]
    public function lEmpreinteChangeQuandLePrixChange(): void
    {
        $a = $this->produit(100);
        $id = $a->getId()->toRfc4122();
        $avant = $this->panier([$a], [$id => 1])->getEmpreinte();

        $a->setPriceInCents(101);

        self::assertNotSame($avant, $this->panier([$a], [$id => 1])->getEmpreinte(), "Un centime d'écart doit changer l'empreinte.");
    }

    #[Test]
    public function lEmpreinteChangeQuandUneLigneDisparait(): void
    {
        $a = $this->produit(100);
        $b = $this->produit(200);
        $idA = $a->getId()->toRfc4122();
        $idB = $b->getId()->toRfc4122();

        self::assertNotSame(
            $this->panier([$a, $b], [$idA => 1, $idB => 1])->getEmpreinte(),
            $this->panier([$a], [$idA => 1, $idB => 1])->getEmpreinte(),
            "Un produit retiré du catalogue doit changer l'empreinte.",
        );
    }

    #[Test]
    public function lEmpreinteChangeQuandLeStockPlafonneLaQuantite(): void
    {
        $a = $this->produit(100, stock: 5);
        $id = $a->getId()->toRfc4122();
        $avant = $this->panier([$a], [$id => 4])->getEmpreinte();

        $a->setStock(2);

        self::assertNotSame($avant, $this->panier([$a], [$id => 4])->getEmpreinte(), "Le plafonnement au stock doit changer l'empreinte.");
    }

    #[Test]
    public function lEmpreinteEstStablePourLeMemeContenu(): void
    {
        $a = $this->produit(100);
        $id = $a->getId()->toRfc4122();

        self::assertSame(
            $this->panier([$a], [$id => 3])->getEmpreinte(),
            $this->panier([$a], [$id => 3])->getEmpreinte(),
            'Même contenu, même empreinte.',
        );
    }
}
