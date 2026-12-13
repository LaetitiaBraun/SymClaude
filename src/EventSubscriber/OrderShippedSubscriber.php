<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Enum\Transporteur;
use App\Expedition\GenerateurNumeroSuivi;
use App\Workflow\DonneesExpedition;
use App\Workflow\OrderContext;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * Données d'expédition (ADR 0012 § 2) : avant l'écriture du marking, complète le contexte du workflow avec le
 * transporteur et un numéro de suivi, que Order::setMarking() pose ensuite sans setter. Un contexte déjà fourni
 * (fabriques de démo, numéros déterministes) est conservé. Posées aussi avec `sans_effets` : ce ne sont pas des effets.
 */
final class OrderShippedSubscriber
{
    public function __construct(private readonly GenerateurNumeroSuivi $generateur)
    {
    }

    #[AsEventListener(event: 'workflow.order_process.transition.ship')]
    public function preparerLExpedition(TransitionEvent $event): void
    {
        if (!$event->getSubject() instanceof Order) {
            return;
        }

        $contexte = $event->getContext();
        if (($contexte[OrderContext::EXPEDITION] ?? null) instanceof DonneesExpedition) {
            return;
        }

        $contexte[OrderContext::EXPEDITION] = new DonneesExpedition(Transporteur::parDefaut(), $this->generateur->generer());
        $event->setContext($contexte);
    }
}
