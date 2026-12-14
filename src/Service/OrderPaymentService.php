<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Enum\MotifAnnulation;
use App\Enum\PaymentOutcome;
use App\Exception\CaptureRefuseeException;
use App\Exception\QuotaDemoDepasseException;
use App\Exception\StockInsuffisantException;
use App\Payment\PaiementAutorise;
use App\Payment\Passerelle;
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

    /**
     * @param PaiementAutorise|null $paiement paiement autorisé par la passerelle (Stripe : `pi_…`) ; nul = paiement simulé
     *                                        (référence `SIMU-PAY-<uuid>`), posé avec la passerelle par setMarking(Paid)
     */
    public function payer(Order $order, ?PaiementAutorise $paiement = null): PaymentOutcome
    {
        $id = $order->getId();
        $paiement ??= new PaiementAutorise(Passerelle::Simulee, 'SIMU-PAY-'.$id->toRfc4122(), $order->getTotalInCents());

        try {
            return $this->transitioner->appliquer($order, OrderTransition::PAY, [OrderContext::PAIEMENT => $paiement])
                ? PaymentOutcome::Paid
                : PaymentOutcome::AlreadyProcessed;
        } catch (QuotaDemoDepasseException) {
            // Transaction annulée : rien n'est décrémenté et la commande reste payable une fois la fenêtre écoulée.
            // L'EntityManager a été fermé par wrapInTransaction() : on le réinitialise pour la suite.
            $this->registry->resetManager();

            return PaymentOutcome::QuotaExceeded;
        } catch (CaptureRefuseeException $e) {
            // La passerelle n'a pas capturé : transaction annulée (stock et quota intacts), la commande reste payable.
            // Issue incertaine : l'appelant relit le PaymentIntent (la capture a pu réussir chez Stripe).
            $this->registry->resetManager();

            return $e->incertaine ? PaymentOutcome::CaptureIncertaine : PaymentOutcome::CaptureRefused;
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
