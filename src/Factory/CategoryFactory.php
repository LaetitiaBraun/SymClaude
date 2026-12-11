<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Fabrique de catégories de pianos.
 *
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    /**
     * Le nom et le slug sont uniques en base (UNIQ_CATEGORY_NAME, UNIQ_CATEGORY_SLUG) : valeurs par défaut uniques.
     *
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        $numero = self::faker()->unique()->numerify('###');

        return [
            'name' => 'Catégorie '.$numero,
            'slug' => 'categorie-'.$numero,
        ];
    }
}
