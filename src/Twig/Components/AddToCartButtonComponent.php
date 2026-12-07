<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Exception\PanierException;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bouton « Ajouter au panier » de la fiche piano.
 */
#[AsLiveComponent]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public Product $product;

    /** Message de retour affiché après l'action. */
    #[LiveProp]
    public ?string $message = null;

    #[LiveProp]
    public bool $success = false;

    public function __construct(private readonly CartService $cart)
    {
    }

    #[LiveAction]
    public function add(): void
    {
        try {
            $added = $this->cart->add($this->product);
        } catch (PanierException $e) {
            $this->success = false;
            $this->message = $e->getMessage();

            return;
        }

        if (0 === $added) {
            $this->success = false;
            $this->message = 'Vous avez déjà la quantité maximale de ce piano dans votre panier (stock disponible ou limite de la démonstration).';

            return;
        }

        $this->success = true;
        $this->message = 'Ajouté au panier';
        $this->emit('panier:modifie');
    }
}
