<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Enum\RefundOutcome;
use App\Exception\RemboursementRefuseException;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;

/**
 * Remboursement d'une commande (ADR 0012 § 3) : transition `refund` par OrderTransitioner, dont l'écouteur
 * sollicite la passerelle. Un refus annule la transaction ; l'EntityManager, fermé par wrapInTransaction(),
 * est réinitialisé comme dans OrderPaymentService.
 */
class OrderRefundService
{
    public function __construct(
        private readonly OrderTransitioner $transitioner,
        private readonly ManagerRegistry $registry,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function rembourser(Order $order): RefundOutcome
    {
        $id = $order->getId();

        try {
            return $this->transitioner->appliquer($order, OrderTransition::REFUND)
                ? RefundOutcome::Refunded
                : RefundOutcome::AlreadyProcessed;
        } catch (RemboursementRefuseException $e) {
            $this->registry->resetManager();
            $this->logger->warning('Remboursement refusé par la passerelle : commande {commande}.', ['commande' => $id->toRfc4122()]);

            return RefundOutcome::GatewayRefused;
        }
    }
}
