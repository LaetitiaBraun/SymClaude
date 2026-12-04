<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Workflow\OrderContext;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Remise en stock au remboursement d'une commande non expédiée (ADR 0007, § 5), dans la
 * transaction d'OrderTransitioner : une erreur SQL annule tout le remboursement.
 */
final class OrderRefundedSubscriber
{
    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(event: 'workflow.order_process.completed.refund')]
    public function remettreEnStock(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order || true === ($event->getContext()[OrderContext::SANS_EFFETS] ?? false)) {
            return;
        }

        // La state_machine découpe `refund` par source : seule la source `paid` remet en stock.
        if (!\in_array(OrderStatus::Paid->value, $event->getTransition()?->getFroms() ?? [], true)) {
            return;
        }

        // Même ordre par produit que le paiement (contre les interblocages).
        $lignes = $order->getItems()->toArray();
        usort($lignes, static fn ($a, $b): int => strcmp((string) $a->getProduct()?->getId()->toRfc4122(), (string) $b->getProduct()?->getId()->toRfc4122()));

        foreach ($lignes as $ligne) {
            $produit = $ligne->getProduct();
            // Produit désactivé : remis quand même (le stock décrit l'inventaire physique).
            $modifiees = null === $produit ? 0 : $this->connection->executeStatement(
                'UPDATE product SET stock = stock + :quantite WHERE id = :id',
                ['quantite' => $ligne->getQuantity(), 'id' => $produit->getId()],
                ['quantite' => ParameterType::INTEGER, 'id' => UuidType::NAME],
            );

            if (1 !== $modifiees) {
                $this->logger->warning('Remise en stock impossible (produit supprimé) : commande {commande}, ligne « {produit} ».', [
                    'commande' => $order->getId()->toRfc4122(),
                    'produit' => $ligne->getProductName(),
                ]);
            }
        }
    }
}
