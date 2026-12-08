<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Enum\Langue;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Langue des pages d'erreur (ADR 0010 § 1). Quand aucune route n'a été trouvée (404 sur `/en/inconnu`),
 * la locale n'a pas été posée par le routeur : elle est déduite du premier segment du chemin
 * (`/en/…`, `/ja/…`), sinon le français reste la langue. Les autres erreurs gardent la locale de leur route.
 */
final class LocaleDesErreursSubscriber
{
    // Avant ErrorListener (priorité 0), qui prépare la sous-requête de la page d'erreur.
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 10)]
    public function onException(ExceptionEvent $event): void
    {
        $requete = $event->getRequest();
        if ($requete->attributes->has('_locale')) {
            return;
        }

        $segment = explode('/', ltrim($requete->getPathInfo(), '/'), 2)[0];
        $langue = Langue::tryFrom($segment);
        if (null !== $langue && Langue::parDefaut() !== $langue) {
            $requete->setLocale($langue->value);
        }
    }
}
