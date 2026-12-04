<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataFixtures;

use App\DataFixtures\AppFixtures;
use App\DataFixtures\GardeEnvironnement;
use Doctrine\Persistence\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GardeEnvironnementTest extends TestCase
{
    #[Test]
    #[DataProvider('environnementsAutorises')]
    public function dev_et_test_sont_autorises(string $environnement): void
    {
        GardeEnvironnement::verifier($environnement);

        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{string}> */
    public static function environnementsAutorises(): iterable
    {
        yield 'dev' => ['dev'];
        yield 'test' => ['test'];
    }

    #[Test]
    #[DataProvider('environnementsRefuses')]
    public function les_autres_environnements_sont_refuses(string $environnement): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('réservé à « dev » et « test »');

        GardeEnvironnement::verifier($environnement);
    }

    /** @return iterable<string, array{string}> */
    public static function environnementsRefuses(): iterable
    {
        yield 'prod' => ['prod'];
        yield 'preprod' => ['preprod'];
        yield 'staging' => ['staging'];
        yield 'vide' => [''];
    }

    #[Test]
    public function les_fixtures_refusent_de_se_charger_en_prod_avant_toute_ecriture(): void
    {
        $manager = $this->createMock(ObjectManager::class);
        $manager->expects(self::never())->method('persist');
        $manager->expects(self::never())->method('flush');

        $this->expectException(\LogicException::class);

        (new AppFixtures('prod'))->load($manager);
    }
}
