<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(ProductRepository::class)]
final class ProductRepositoryFindActiveByIdsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function depot(): ProductRepository
    {
        return self::getContainer()->get(ProductRepository::class);
    }

    #[Test]
    public function uneListeVideRenvoieUnTableauVide(): void
    {
        self::assertSame([], $this->depot()->findActiveByIds([]));
    }

    #[Test]
    public function desIdentifiantsInvalidesSontIgnores(): void
    {
        $produit = ProductFactory::createOne();

        self::assertSame([], $this->depot()->findActiveByIds(['abc', '', '123']), 'Que des identifiants invalides : aucun résultat.');

        $trouves = $this->depot()->findActiveByIds(['abc', $produit->getId()->toRfc4122()]);
        self::assertCount(1, $trouves, 'Un identifiant valide mêlé à un invalide doit être trouvé.');
        self::assertTrue($produit->getId()->equals($trouves[0]->getId()));
    }

    #[Test]
    public function lesProduitsInactifsSontExclus(): void
    {
        $actif = ProductFactory::createOne(['active' => true]);
        $inactif = ProductFactory::createOne(['active' => false]);

        $trouves = $this->depot()->findActiveByIds([$actif->getId()->toRfc4122(), $inactif->getId()->toRfc4122()]);

        self::assertCount(1, $trouves, 'Le produit inactif ne doit pas être renvoyé.');
        self::assertTrue($actif->getId()->equals($trouves[0]->getId()));
    }
}
