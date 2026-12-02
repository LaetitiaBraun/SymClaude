<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Workflow\OrderTransition;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Défense en profondeur : une commande sans ligne ne peut pas être validée.
 */
final class OrderCheckoutGuardSubscriber
{
    #[AsEventListener(event: 'workflow.order_process.guard.' . OrderTransition::CHECKOUT)]
    public function onGuard(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order && $order->getItems()->isEmpty()) {
            $event->addTransitionBlocker(new TransitionBlocker('La commande ne contient aucune ligne.', 'commande_vide'));
        }
    }
}
