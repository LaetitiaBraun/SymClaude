<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Enum\MotifAnnulation;
use App\Enum\PaymentOutcome;
use App\Exception\QuotaDemoDepasseException;
use App\Exception\StockInsuffisantException;
use App\Repository\OrderRepository;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Règle métier du paiement réussi : transition `pay`, ou annulation si le stock manque.
 */
class OrderPaymentService
{
    public function __construct(
        private readonly OrderTransitioner $transitioner,
        private readonly OrderRepository $orders,
        private readonly ManagerRegistry $registry,
    ) {
    }

    public function payer(Order $order): PaymentOutcome
    {
        $id = $order->getId();

        try {
            return $this->transitioner->appliquer($order, OrderTransition::PAY)
                ? PaymentOutcome::Paid
                : PaymentOutcome::AlreadyProcessed;
        } catch (QuotaDemoDepasseException) {
            // Transaction annulée : rien n'est décrémenté et la commande reste payable une fois la fenêtre écoulée.
            // L'EntityManager a été fermé par wrapInTransaction() : on le réinitialise pour la suite.
            $this->registry->resetManager();

            return PaymentOutcome::QuotaExceeded;
        } catch (StockInsuffisantException) {
            // La transaction de `pay` est annulée et wrapInTransaction() a fermé l'EntityManager :
            // on repart d'un EntityManager neuf pour annuler la commande dans une nouvelle transaction.
            $this->registry->resetManager();

            $fresh = $this->orders->find($id);

            // Commande introuvable ou plus annulable (traitée entre-temps) : on ne prétend pas
            // l'avoir annulée pour rupture de stock.
            if (null === $fresh || !$this->transitioner->appliquer($fresh, OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::RuptureDeStock])) {
                return PaymentOutcome::AlreadyProcessed;
            }

            return PaymentOutcome::OutOfStock;
        }
    }
}
