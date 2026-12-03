<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\Product;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Fabrique de commandes (ADR 0006). Le statut n'est jamais posé directement : les lignes sont ajoutées
 * par Order::addItem() (snapshot, total en centimes), puis les transitions sont jouées par le workflow
 * `order_process`. Les hooks s'exécutent dans l'ordre d'appel : appeler d'abord avecLignes(), puis l'état.
 *
 * Exemple : OrderFactory::new()->avecLignes([[$piano, 2]])->payee()->create(['user' => $cliente]);
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public function __construct(
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return Order::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
        ];
    }

    /**
     * Ajoute des lignes de commande (snapshot du produit à cet instant).
     *
     * @param list<array{0: Product, 1: int}> $lignes paires [produit, quantité]
     */
    public function avecLignes(array $lignes): static
    {
        return $this->afterInstantiate(static function (Order $order) use ($lignes): void {
            foreach ($lignes as [$produit, $quantite]) {
                $order->addItem($produit, $quantite);
            }
        });
    }

    /**
     * Joue les transitions du workflow dans l'ordre (jamais de setStatus ni de setMarking).
     */
    public function avecTransitions(string ...$transitions): static
    {
        return $this->afterInstantiate(function (Order $order) use ($transitions): void {
            foreach ($transitions as $transition) {
                $this->orderProcess->apply($order, $transition, [OrderContext::SANS_EFFETS => true]);
            }
        });
    }

    public function enAttenteDePaiement(): static
    {
        return $this->avecTransitions(OrderTransition::CHECKOUT);
    }

    /**
     * Passage à « payée » par le workflow. Le stock n'est PAS décrémenté ici et aucun email n'est envoyé :
     * le contexte `sans_effets` désactive l'abonné de `completed.pay`.
     */
    public function payee(): static
    {
        return $this->avecTransitions(OrderTransition::CHECKOUT, OrderTransition::PAY);
    }

    public function expediee(): static
    {
        return $this->avecTransitions(OrderTransition::CHECKOUT, OrderTransition::PAY, OrderTransition::SHIP);
    }

    public function annulee(): static
    {
        return $this->avecTransitions(OrderTransition::CHECKOUT, OrderTransition::CANCEL);
    }

    public function remboursee(): static
    {
        return $this->avecTransitions(OrderTransition::CHECKOUT, OrderTransition::PAY, OrderTransition::REFUND);
    }
}
