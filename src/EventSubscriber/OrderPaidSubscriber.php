<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Exception\QuotaDemoDepasseException;
use App\Exception\StockInsuffisantException;
use App\Service\OrderConfirmationMailer;
use App\Service\QuotaDemoService;
use App\Workflow\OrderContext;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Effets du paiement (CLAUDE.md §4.3, ADR 0006 § 3 et 5), dans la transaction d'OrderTransitioner :
 * 1. décrément atomique du stock (priorité haute), produits actifs seulement ; un échec annule tout le paiement ;
 * 2. email de confirmation en dernier (priorité basse) ; un échec d'envoi est journalisé sans annuler le paiement.
 */
final class OrderPaidSubscriber
{
    private const EVENT = 'workflow.order_process.completed.pay';

    public function __construct(
        private readonly Connection $connection,
        private readonly QuotaDemoService $quota,
        private readonly OrderConfirmationMailer $confirmationMailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Quota de la démo (ADR 0009 § 8), avant tout décrément : plusieurs commandes en attente créées avant
     * le premier paiement ne doivent pas contourner la limite. Le refus annule la transaction de `pay`.
     *
     * @throws QuotaDemoDepasseException
     */
    #[AsEventListener(event: self::EVENT, priority: 20)]
    public function verifierLeQuota(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order || $this->sansEffets($event)) {
            return;
        }

        $exemplaires = array_sum(array_map(static fn ($item): int => $item->getQuantity(), $order->getItems()->toArray()));
        $this->quota->verifierPaiement($order->getUser(), $order->getId(), $exemplaires);
    }

    /**
     * @throws StockInsuffisantException si une ligne ne peut plus être honorée
     */
    #[AsEventListener(event: self::EVENT, priority: 10)]
    public function decrementerLeStock(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order || $this->sansEffets($event)) {
            return;
        }

        // Ordre stable par produit : deux paiements concurrents verrouillent les lignes dans le même ordre.
        $items = $order->getItems()->toArray();
        usort($items, static fn ($a, $b): int => strcmp((string) $a->getProduct()?->getId()->toRfc4122(), (string) $b->getProduct()?->getId()->toRfc4122()));

        foreach ($items as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                throw new StockInsuffisantException($item->getProductName());
            }

            // Atomique : la condition et l'écriture tiennent en une seule requête (pas de survente).
            // Un produit retiré du catalogue (active = 0) pendant l'attente n'est plus vendu.
            $updated = $this->connection->executeStatement(
                'UPDATE product SET stock = stock - :quantite WHERE id = :id AND active = 1 AND stock >= :quantite',
                ['quantite' => $item->getQuantity(), 'id' => $product->getId()],
                ['quantite' => ParameterType::INTEGER, 'id' => UuidType::NAME],
            );

            if (1 !== $updated) {
                throw new StockInsuffisantException($item->getProductName());
            }
        }
    }

    /**
     * Données de démo et de test : l'état est posé sans effets de bord (voir OrderContext::SANS_EFFETS).
     */
    private function sansEffets(CompletedEvent $event): bool
    {
        return true === ($event->getContext()[OrderContext::SANS_EFFETS] ?? false);
    }

    #[AsEventListener(event: self::EVENT, priority: -10)]
    public function envoyerLEmail(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order || $this->sansEffets($event)) {
            return;
        }

        try {
            $this->confirmationMailer->send($order);
        } catch (\Throwable $e) {
            // Le paiement est acquis : on journalise sans l'annuler.
            $this->logger->error('Échec de l\'envoi de l\'email de confirmation de la commande {order}.', [
                'order' => $order->getId()->toRfc4122(),
                'exception' => $e::class,
            ]);
        }
    }
}
