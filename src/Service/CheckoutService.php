<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Entity\User;
use App\Exception\CommandeException;
use App\Exception\QuotaDemoDepasseException;
use App\Workflow\OrderTransition;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Translation\TranslatableMessage;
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
        private readonly QuotaDemoService $quota,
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
            throw new CommandeException(new TranslatableMessage('commande.erreur.email_non_confirme'), 'Vous devez confirmer votre adresse email avant de commander.');
        }

        $lines = $this->cart->getLines();
        if ([] === $lines) {
            throw new CommandeException(new TranslatableMessage('commande.erreur.panier_vide'), 'Votre panier est vide.');
        }

        // Limite de la démo, revérifiée ici même si le panier la applique déjà à la lecture (défense en profondeur).
        foreach ($lines as $line) {
            if ($line->quantity > $this->cart->getQuantiteMaxParLigne()) {
                throw new CommandeException(new TranslatableMessage('commande.erreur.quantite_max', ['max' => $this->cart->getQuantiteMaxParLigne()]), \sprintf('Vous ne pouvez commander que %d exemplaire(s) de chaque piano.', $this->cart->getQuantiteMaxParLigne()));
            }
        }

        // Quota de la démo : exemplaires déjà payés sur 24 h + ceux de cette commande (revérifié au paiement).
        try {
            $this->quota->verifierCommande($user, $this->cart->getItemCount());
        } catch (QuotaDemoDepasseException $e) {
            throw new CommandeException($e->affichable, $e->getMessage(), 0, $e);
        }

        if (!hash_equals($this->cart->getEmpreinte(), $empreinte)) {
            throw new CommandeException(new TranslatableMessage('commande.erreur.panier_modifie'), 'Votre panier a changé depuis l’affichage du récapitulatif (prix, quantité ou disponibilité). Vérifiez-le puis validez à nouveau.');
        }

        if ($this->cart->getTotalInCents() > self::MAX_TOTAL_IN_CENTS) {
            throw new CommandeException(new TranslatableMessage('commande.erreur.montant_maximal'), 'Le montant de la commande dépasse le maximum autorisé.');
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
