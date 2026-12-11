<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\CatalogueQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

#[CoversClass(CatalogueQuery::class)]
final class CatalogueQueryTest extends TestCase
{
    private function nombreDErreurs(CatalogueQuery $query): int
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        return \count($validateur->validate($query));
    }

    #[Test]
    public function parDefautAucuneCategorieEtPageUn(): void
    {
        $query = new CatalogueQuery();

        self::assertNull($query->categorie, 'Par défaut, aucun filtre de catégorie.');
        self::assertSame(1, $query->page);
        self::assertSame(0, $this->nombreDErreurs($query));
    }

    #[Test]
    #[DataProvider('slugsValides')]
    public function unSlugBienFormeEstAccepte(string $slug): void
    {
        self::assertSame(0, $this->nombreDErreurs(new CatalogueQuery(1, $slug)), 'Le slug « '.$slug.' » doit être valide.');
    }

    /** @return iterable<string, array{string}> */
    public static function slugsValides(): iterable
    {
        yield 'mot simple' => ['pianos'];
        yield 'avec tirets' => ['pianos-a-queue'];
        yield 'avec chiffres' => ['serie-2'];
        yield 'cent caractères' => [str_repeat('a', 100)];
    }

    #[Test]
    #[DataProvider('slugsMalFormes')]
    public function unSlugMalFormeEstRefuse(string $slug): void
    {
        self::assertGreaterThan(0, $this->nombreDErreurs(new CatalogueQuery(1, $slug)), 'Le slug « '.$slug.' » doit être refusé.');
    }

    /** @return iterable<string, array{string}> */
    public static function slugsMalFormes(): iterable
    {
        yield 'majuscules' => ['Pianos'];
        yield 'espace' => ['pianos droits'];
        yield 'souligné' => ['pianos_droits'];
        yield 'accent' => ['pianos-à-queue'];
        yield 'tiret initial' => ['-pianos'];
        yield 'tiret final' => ['pianos-'];
        yield 'double tiret' => ['pianos--droits'];
        yield 'injection' => ["a' OR 1=1 --"];
        yield 'japonais' => ['グランド'];
    }

    #[Test]
    public function unSlugDeCentUnCaracteresEstRefuse(): void
    {
        self::assertGreaterThan(0, $this->nombreDErreurs(new CatalogueQuery(1, str_repeat('a', 101))), 'Plus de 100 caractères : refusé.');
    }
}
