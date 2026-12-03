<?php

declare(strict_types=1);

namespace App\Cart;

use App\Entity\Product;

/**
 * Ligne de panier calculée à la lecture (le panier en session ne contient que uuid => quantité).
 */
final readonly class CartLine
{
    public int $lineTotalInCents;

    public function __construct(
        public Product $product,
        public int $quantity,
    ) {
        $this->lineTotalInCents = $product->getPriceInCents() * $quantity;
    }
}
