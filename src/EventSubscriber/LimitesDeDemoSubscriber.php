<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Limites de la démonstration publique (ADR 0009 § 8) : le paiement simulé décrémente le vrai stock,
 * donc la validation d'une commande, le démarrage du paiement et les actions de paiement sont bornées par compte (UUID de
 * l'utilisateur, jamais l'IP). Réponse 429 avec `Retry-After`, comme les autres limiteurs.
 *
 * Posé sur `kernel.controller` (après le pare-feu, avant la résolution des arguments) pour que les
 * contrôleurs restent sans logique de limitation. Chaque POST compte, qu'il aboutisse ou non.
 */
final class LimitesDeDemoSubscriber
{
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        #[Autowire(service: 'limiter.commande_validation')]
        #[Target('commande_validation')]
        private readonly RateLimiterFactoryInterface $commandeValidationLimiter,
        #[Autowire(service: 'limiter.paiement_simule')]
        #[Target('paiement_simule')]
        private readonly RateLimiterFactoryInterface $paiementSimuleLimiter,
        #[Autowire(service: 'limiter.paiement_demarrage')]
        #[Target('paiement_demarrage')]
        private readonly RateLimiterFactoryInterface $paiementDemarrageLimiter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[AsEventListener(event: KernelEvents::CONTROLLER)]
    public function onController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest() || !$event->getRequest()->isMethod('POST')) {
            return;
        }

        $limiteur = match ($event->getRequest()->attributes->get('_route')) {
            'app_commande_valider' => $this->commandeValidationLimiter,
            'app_commande_payer' => $this->paiementDemarrageLimiter,
            'app_paiement_succes', 'app_paiement_echec', 'app_paiement_abandon' => $this->paiementSimuleLimiter,
            default => null,
        };
        if (null === $limiteur) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof User) {
            return; // Anonyme : refusé en amont par access_control.
        }

        $limite = $limiteur->create($user->getId()->toRfc4122())->consume(1);
        if (!$limite->isAccepted()) {
            $attente = $limite->getRetryAfter()->getTimestamp() - time();

            throw new TooManyRequestsHttpException(max(1, $attente), $this->translator->trans('demo.limite_atteinte'));
        }
    }
}
