<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Mode démonstration actif (`DEMO_BANDEAU=1`) : le site ne doit pas être indexé (ADR 0009 § 8).
 * nginx pose le même en-tête en préproduction ; celui-ci protège aussi les autres environnements.
 */
final class NonIndexationDemoSubscriber
{
    public function __construct(
        #[Autowire('%app.demo.bandeau%')]
        private readonly bool $demoActive,
    ) {
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onResponse(ResponseEvent $event): void
    {
        if ($this->demoActive && $event->isMainRequest()) {
            $event->getResponse()->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
