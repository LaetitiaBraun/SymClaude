<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Enum\Langue;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Détection de la langue (ADR 0010 § 1, option b) : seule la page d'accueil française (`/`) est redirigée (302) vers
 * `/en/` ou `/ja/`. Un cookie `langue` valide décide : `en` ou `ja` redirige (même si `Accept-Language` préfère une
 * autre langue), `fr` ne redirige pas. Sans cookie valide (absent, invalide, tableau), `Accept-Language` décide
 * (`fr` par défaut). Aucune redirection pour les autres pages, les méthodes
 * autres que GET/HEAD, les sous-requêtes ni une chaîne de requête (`page`, etc.). Aucune boucle possible : la cible
 * (`/en/`, `/ja/`) a la locale `en` ou `ja`, donc n'est jamais concernée. La réponse porte `Vary: Accept-Language, Cookie`.
 */
final class RedirectionAccueilSubscriber
{
    private const ROUTE_ACCUEIL = 'app_catalogue';
    private const COOKIE = 'langue';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    // Après le routeur (priorité 32), qui pose `_route` et `_locale`.
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 20)]
    public function surRequete(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$this->estAccueilFrancais($request) || '' !== (string) $request->getQueryString()) {
            return;
        }
        $langue = $this->langueDuCookie($request)
            ?? Langue::tryFrom((string) $request->getPreferredLanguage(Langue::codes()));
        if (null === $langue || Langue::parDefaut() === $langue) {
            return;
        }

        $reponse = new RedirectResponse($this->urlGenerator->generate(self::ROUTE_ACCUEIL, ['_locale' => $langue->value]), 302);
        $this->ajouterVary($reponse);
        $event->setResponse($reponse);
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function surReponse(ResponseEvent $event): void
    {
        if ($event->isMainRequest() && $this->estAccueilFrancais($event->getRequest())) {
            $this->ajouterVary($event->getResponse());
        }
    }

    /** Ajoute `Accept-Language` et `Cookie` à `Vary` sans doublon (la réponse de redirection repasse par `surReponse`). */
    private function ajouterVary(Response $reponse): void
    {
        $reponse->setVary(array_values(array_unique([...$reponse->getVary(), 'Accept-Language', 'Cookie'])));
    }

    private function estAccueilFrancais(Request $request): bool
    {
        return $request->isMethod('GET') || $request->isMethod('HEAD')
            ? self::ROUTE_ACCUEIL === $request->attributes->get('_route') && Langue::parDefaut()->value === $request->attributes->get('_locale')
            : false;
    }

    /** Langue du cookie, strictement validée contre l'enum ; toute autre valeur (ou un cookie en tableau) est ignorée. */
    private function langueDuCookie(Request $request): ?Langue
    {
        $valeur = $request->cookies->all()[self::COOKIE] ?? null;

        return \is_string($valeur) ? Langue::tryFrom($valeur) : null;
    }
}
