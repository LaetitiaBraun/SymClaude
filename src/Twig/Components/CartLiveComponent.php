<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Cart\CartLine;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Contenu de la page /panier : lignes, quantités, retrait, sous-total.
 */
#[AsLiveComponent]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cart)
    {
    }

    /**
     * @return array<string, CartLine>
     */
    public function getLines(): array
    {
        return $this->cart->getLines();
    }

    /**
     * Plafond d'exemplaires par ligne (désactive le bouton « + » une fois atteint).
     */
    public function getQuantiteMax(): int
    {
        return $this->cart->getQuantiteMaxParLigne();
    }

    public function getTotalInCents(): int
    {
        return $this->cart->getTotalInCents();
    }

    #[LiveAction]
    public function increment(#[LiveArg] string $id): void
    {
        $line = $this->cart->getLines()[$id] ?? null;
        if (null !== $line) {
            $this->cart->setQuantity($id, $line->quantity + 1);
        }
        $this->emit('panier:modifie');
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $id): void
    {
        $line = $this->cart->getLines()[$id] ?? null;
        if (null !== $line) {
            $this->cart->setQuantity($id, $line->quantity - 1);
        }
        $this->emit('panier:modifie');
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $id): void
    {
        $this->cart->remove($id);
        $this->emit('panier:modifie');
    }
}
