<?php

declare(strict_types=1);

namespace App\Webhook;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limiteur du webhook (`webhook_stripe`, ADR 0013 § 4) : 120 requêtes par minute et par IP, consommées avant toute
 * lecture du corps. Au-delà : 429 avec `Retry-After` (Stripe réessaie). Écouteur de requête posé avant le routeur : il ne
 * dépend ni de la session ni du pare-feu (la route n'a ni l'un ni l'autre).
 */
final class LimiteurWebhookSubscriber
{
    public function __construct(
        #[Autowire(service: 'limiter.webhook_stripe')]
        #[Target('webhook_stripe')]
        private readonly RateLimiterFactoryInterface $limiteur,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 64)]
    public function limiter(RequestEvent $event): void
    {
        $requete = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($requete->getPathInfo(), '/webhook/')) {
            return;
        }

        $limite = $this->limiteur->create($requete->getClientIp() ?? 'inconnue')->consume();
        if (!$limite->isAccepted()) {
            $attente = max(1, $limite->getRetryAfter()->getTimestamp() - time());
            $event->setResponse(new Response('', Response::HTTP_TOO_MANY_REQUESTS, ['Retry-After' => (string) $attente]));
        }
    }
}
