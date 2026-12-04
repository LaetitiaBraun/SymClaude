<?php

declare(strict_types=1);

namespace App\Twig;

use App\Catalogue\VoixDePiano;
use App\Entity\Product;
use Twig\Attribute\AsTwigFunction;

/**
 * Expose `longueur_piano(product)` aux gabarits : longueur en cm pour la synthèse sonore.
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
}
