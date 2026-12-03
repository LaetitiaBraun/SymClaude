<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Entity\User;
use App\Exception\CommandeException;
use App\Workflow\OrderTransition;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transforme le panier en session en commande « en attente de paiement » (ADR 0006).
 * Le stock n'est pas modifié ici : le décrément a lieu au paiement.
 */
class CheckoutService
{
    private const MAX_TOTAL_IN_CENTS = 2147483647;

    public function __construct(
        private readonly CartService $cart,
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * @throws CommandeException contrôle préalable refusé ; le panier est alors conservé
     */
    public function passerCommande(User $user, string $empreinte): Order
    {
        // Contrôles hors transaction : wrapInTransaction() ferme l'EntityManager en cas d'exception.
        if (!$user->isVerified()) {
            throw new CommandeException('Vous devez confirmer votre adresse email avant de commander.');
        }

        $lines = $this->cart->getLines();
        if ([] === $lines) {
            throw new CommandeException('Votre panier est vide.');
        }

        if (!hash_equals($this->cart->getEmpreinte(), $empreinte)) {
            throw new CommandeException('Votre panier a changé depuis l’affichage du récapitulatif (prix, quantité ou disponibilité). Vérifiez-le puis validez à nouveau.');
        }

        if ($this->cart->getTotalInCents() > self::MAX_TOTAL_IN_CENTS) {
            throw new CommandeException('Le montant de la commande dépasse le maximum autorisé.');
        }

        $order = $this->entityManager->wrapInTransaction(function () use ($user, $lines): Order {
            $order = new Order($user);
            foreach ($lines as $line) {
                $order->addItem($line->product, $line->quantity);
            }
            $this->entityManager->persist($order);
            $this->orderProcess->apply($order, OrderTransition::CHECKOUT);

            return $order;
        });

        // Seulement après la validation de la transaction : un échec laisse le panier intact.
        $this->cart->clear();

        return $order;
    }
}
