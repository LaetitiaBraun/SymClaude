<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Exception\RemboursementRefuseException;
use App\Payment\PaymentGatewayInterface;
use App\Payment\Remboursement;
use App\Workflow\OrderContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * Remboursement par la passerelle (ADR 0012 § 3), dans la transaction verrouillée d'OrderTransitioner et avant
 * l'écriture du marking : un refus annule tout. Le remboursement est placé dans le contexte du workflow, d'où
 * Order::setMarking() tire la date et la référence. Avec `sans_effets` (fabriques), la passerelle n'est pas appelée.
 */
final class OrderRefundGatewaySubscriber
{
    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @throws RemboursementRefuseException si la passerelle refuse
     */
    #[AsEventListener(event: 'workflow.order_process.transition.refund')]
    public function rembourser(TransitionEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        $contexte = $event->getContext();
        if (true === ($contexte[OrderContext::SANS_EFFETS] ?? false)) {
            $remboursement = new Remboursement('DEMO-RB-'.$order->getId()->toRfc4122(), $order->getTotalInCents());
        } else {
            $remboursement = $this->gateway->refund($order);

            if ($remboursement->montantEnCentimes !== $order->getTotalInCents()) {
                throw new \LogicException(\sprintf('Montant remboursé incohérent : %d centimes pour une commande de %d centimes.', $remboursement->montantEnCentimes, $order->getTotalInCents()));
            }

            // Journal pour retrouver l'argent rendu si la suite de la transaction échoue (le contrat exige l'idempotence).
            $this->logger->info('Remboursement accepté par la passerelle : commande {commande}, référence {reference}.', [
                'commande' => $order->getId()->toRfc4122(),
                'reference' => $remboursement->reference,
            ]);
        }

        $contexte[OrderContext::REMBOURSEMENT] = $remboursement;
        $event->setContext($contexte);
    }
}
