<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Enum\FormeDePiano;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

#[CoversClass(Category::class)]
final class CategoryTest extends TestCase
{
    #[Test]
    public function toStringRenvoieLeNom(): void
    {
        $categorie = (new Category())->setName('Pianos à queue');

        self::assertSame('Pianos à queue', (string) $categorie);
    }

    #[Test]
    public function lIdentifiantEstUnUuidV7(): void
    {
        self::assertInstanceOf(UuidV7::class, (new Category())->getId(), 'UUIDv7 attendu.');
    }

    #[Test]
    public function laFormeParDefautEstQueue(): void
    {
        self::assertSame(FormeDePiano::Queue, (new Category())->getForme(), 'Une nouvelle catégorie est à queue par défaut.');
    }

    #[Test]
    public function laFormeSeCorrige(): void
    {
        $categorie = (new Category())->setForme(FormeDePiano::Droit);

        self::assertSame(FormeDePiano::Droit, $categorie->getForme());
    }

    #[Test]
    public function parDefautLeSlugEstVide(): void
    {
        self::assertNull((new Category())->getSlug());
    }

    #[Test]
    public function lePrePersistCalculeLeSlugDepuisLeNomFrancais(): void
    {
        $categorie = (new Category())->setName('Pianos à queue d\'étude');

        $categorie->completerLeSlug();

        self::assertSame('pianos-a-queue-d-etude', $categorie->getSlug(), 'Slug ASCII en minuscules, sans accent.');
    }

    #[Test]
    public function lePrePersistGardeUnSlugDejaSaisi(): void
    {
        $categorie = (new Category())->setName('Pianos droits')->setSlug('droits');

        $categorie->completerLeSlug();

        self::assertSame('droits', $categorie->getSlug(), 'Un slug saisi ne doit jamais être écrasé.');
    }

    #[Test]
    public function lePrePersistRemplaceUnSlugBlanc(): void
    {
        $categorie = (new Category())->setName('Pianos droits')->setSlug('   ');

        $categorie->completerLeSlug();

        self::assertSame('pianos-droits', $categorie->getSlug(), 'Un slug blanc est traité comme vide.');
    }

    #[Test]
    public function lePrePersistTronqueLeSlugACentCaracteres(): void
    {
        $categorie = (new Category())->setName(str_repeat('abcd ', 40));

        $categorie->completerLeSlug();

        self::assertLessThanOrEqual(100, \strlen((string) $categorie->getSlug()), 'Le slug ne doit pas dépasser 100 caractères.');
    }

    #[Test]
    public function lePrePersistNeCasseJamaisLeSlugEnRenommant(): void
    {
        $categorie = (new Category())->setName('Pianos droits');
        $categorie->completerLeSlug();
        $categorie->setName('Verticaux');

        $categorie->completerLeSlug();

        self::assertSame('pianos-droits', $categorie->getSlug(), 'Renommer ne recalcule pas le slug.');
    }
}
