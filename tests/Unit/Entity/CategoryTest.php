<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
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
}
