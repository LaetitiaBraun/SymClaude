<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Enum\MotifAnnulation;
use App\Service\OrderStatusMailer;
use App\Workflow\OrderContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Emails à la cliente après expédition, remboursement et annulation (ADR 0012 § 4), dans la transaction
 * d'OrderTransitioner, en dernier (priorité −10, après la remise en stock). Un échec d'envoi est journalisé sans
 * annuler la transition : le changement d'état est acquis. L'adresse de la cliente n'est jamais journalisée.
 */
final class OrderStatusEmailSubscriber
{
    public function __construct(
        private readonly OrderStatusMailer $mailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(event: 'workflow.order_process.completed.ship', priority: -10)]
    public function apresExpedition(CompletedEvent $event): void
    {
        $this->envoyer($event, 'expédition', $this->mailer->expedition(...));
    }

    #[AsEventListener(event: 'workflow.order_process.completed.refund', priority: -10)]
    public function apresRemboursement(CompletedEvent $event): void
    {
        $this->envoyer($event, 'remboursement', $this->mailer->remboursement(...));
    }

    #[AsEventListener(event: 'workflow.order_process.completed.cancel', priority: -10)]
    public function apresAnnulation(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        // La cliente vient d'agir et voit la confirmation à l'écran : aucun email.
        if ($order instanceof Order && MotifAnnulation::Cliente === $order->getCancellationReason()) {
            return;
        }

        $this->envoyer($event, 'annulation', $this->mailer->annulation(...));
    }

    /**
     * @param callable(Order): void $envoi
     */
    private function envoyer(CompletedEvent $event, string $nature, callable $envoi): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order || true === ($event->getContext()[OrderContext::SANS_EFFETS] ?? false)) {
            return;
        }

        try {
            $envoi($order);
        } catch (\Throwable $e) {
            $this->logger->error('Échec de l\'envoi de l\'email de {nature} de la commande {order}.', [
                'nature' => $nature,
                'order' => $order->getId()->toRfc4122(),
                'exception' => $e::class,
            ]);
        }
    }
}
