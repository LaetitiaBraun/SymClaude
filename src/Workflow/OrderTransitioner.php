<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\Order;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Point d'entrée unique pour changer l'état d'une commande après sa création (ADR 0006, § 3).
 *
 * La ligne de la commande est verrouillée (PESSIMISTIC_WRITE) puis relue : deux requêtes
 * concurrentes (double clic, deux onglets) sont sérialisées et la seconde voit le nouvel état,
 * donc `completed.pay` n'est jamais émis deux fois (ni double décrément, ni double email).
 */
class OrderTransitioner
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * @param array<string, mixed> $context contexte du workflow (motif d'annulation, ...), jamais `sans_effets` hors fabriques
     *
     * @return bool true si la transition a été appliquée, false si elle n'est plus possible (état déjà changé)
     *
     * @throws \Throwable toute exception d'un abonné annule la transaction ; l'EntityManager est alors fermé
     */
    public function appliquer(Order $order, string $transition, array $context = []): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($order, $transition, $context): bool {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            // Pas d'exception ici : elle fermerait l'EntityManager pour un cas normal (double clic).
            if (!$this->orderProcess->can($order, $transition)) {
                return false;
            }

            $this->orderProcess->apply($order, $transition, $context);

            return true;
        });
    }
}
