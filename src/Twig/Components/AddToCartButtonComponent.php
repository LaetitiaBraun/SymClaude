<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Exception\PanierException;
use App\Service\CartService;
use Symfony\Contracts\Translation\TranslatorInterface;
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

    public function __construct(
        private readonly CartService $cart,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[LiveAction]
    public function add(): void
    {
        try {
            $added = $this->cart->add($this->product);
        } catch (PanierException $e) {
            $this->success = false;
            $this->message = $e->affichable->trans($this->translator);

            return;
        }

        if (0 === $added) {
            $this->success = false;
            $this->message = $this->translator->trans('panier.quantite_maximale');

            return;
        }

        $this->success = true;
        $this->message = $this->translator->trans('panier.ajoute');
        $this->emit('panier:modifie');
    }
}
