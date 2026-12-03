<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Compteur d'articles de l'en-tête, rafraîchi quand le panier change.
 */
#[AsLiveComponent]
final class CartCounterComponent
{
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function getCount(): int
    {
        return $this->cart->getItemCount();
    }

    /**
     * Rien à faire : l'événement provoque seulement un nouveau rendu du compteur.
     */
    #[LiveListener('panier:modifie')]
    public function onCartChanged(): void
    {
    }
}
