<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Fabrique de produits (pianos). Prix en centimes (int), jamais de float.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    /**
     * Valeurs par défaut plausibles : de 15 000 € à 180 000 € (en centimes), stock de 0 à 5.
     *
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'name' => 'Piano à queue '.self::faker()->unique()->numerify('Modèle ###'),
            'description' => self::faker()->paragraph(),
            // Arrondi à 100 € près : 1 500 000 à 18 000 000 centimes.
            'priceInCents' => self::faker()->numberBetween(150, 1800) * 10000,
            'stock' => self::faker()->numberBetween(0, 5),
            'active' => true,
            // Une catégorie est obligatoire (clé étrangère non nulle).
            'category' => CategoryFactory::new(),
        ];
    }
}
