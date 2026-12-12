<?php

declare(strict_types=1);

namespace App\Twig;

use App\Catalogue\VoixDePiano;
use App\Entity\Product;
use Twig\Attribute\AsTwigFunction;

/**
 * Expose `longueur_piano(product)` aux gabarits : cote en cm pour la synthèse sonore (bornée selon la forme),
 * et `forme_piano(product)` : forme (`queue` ou `droit`) de la catégorie.
 */
final class VoixDePianoExtension
{
    public function __construct(private readonly VoixDePiano $voixDePiano)
    {
    }

    #[AsTwigFunction('longueur_piano')]
    public function longueur(Product $product): int
    {
        return $this->voixDePiano->longueurEnCm($product);
    }

    #[AsTwigFunction('forme_piano')]
    public function forme(Product $product): string
    {
        return $product->getCategory()->getForme()->value;
    }
}
