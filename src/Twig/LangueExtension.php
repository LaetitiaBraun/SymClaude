<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\Langue;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Données du sélecteur de langue et des liens `hreflang` (ADR 0010 § 1).
 *
 * La même page dans une autre langue s'obtient par `_route` + `_route_params` + paramètres de requête autorisés,
 * avec `_locale` remplacé. En Symfony 7.4, le routeur pose déjà dans `_route` le nom canonique (sans suffixe
 * `.en`) et ne pose pas d'attribut `_canonical_route` (ADR 0010, amendement 1). Sans route
 * (page d'erreur 404), ou pour une route non localisée comme /admin, le lien mène à l'accueil de la langue. Aucune session n'est lue ni démarrée.
 */
final class LangueExtension
{
    /**
     * Routes dont l'adresse porte un jeton ou dépend de la connexion : jamais annoncées en `hreflang`.
     */
    private const ROUTES_PRIVEES = [
        'app_inscription_verifier',
        'app_mot_de_passe_reinitialiser',
    ];

    /**
     * Seuls paramètres de requête recopiés dans les liens de langue (ceux des DTO `#[MapQueryString]`
     * publics). Tout le reste (`_fragment`, paramètres inconnus) est écarté.
     */
    private const PARAMETRES_DE_REQUETE_AUTORISES = ['page', 'categorie'];

    private const PREFIXES_PRIVES = ['app_compte', 'app_commande', 'app_paiement'];

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * @return list<array{code: string, libelle: string, url: string, courante: bool}>
     */
    #[AsTwigFunction('langues_disponibles')]
    public function languesDisponibles(): array
    {
        $courante = $this->requestStack->getCurrentRequest()?->getLocale() ?? Langue::parDefaut()->value;
        $liste = [];
        foreach (Langue::cases() as $langue) {
            $liste[] = [
                'code' => $langue->value,
                'libelle' => $langue->libelle(),
                'url' => $this->urlPour($langue, UrlGeneratorInterface::ABSOLUTE_PATH),
                'courante' => $langue->value === $courante,
            ];
        }

        return $liste;
    }

    /**
     * Liens `hreflang` absolus (avec `x-default` = français) ; vide hors des pages GET publiques.
     *
     * @return list<array{hreflang: string, url: string}>
     */
    #[AsTwigFunction('liens_hreflang')]
    public function liensHreflang(): array
    {
        $requete = $this->requestStack->getCurrentRequest();
        $route = $requete?->attributes->get('_route');
        if (null === $requete || !\is_string($route) || !$requete->isMethod('GET') || $this->estPrivee($route)) {
            return [];
        }

        $liens = [];
        foreach (Langue::cases() as $langue) {
            $liens[] = ['hreflang' => $langue->value, 'url' => $this->urlPour($langue, UrlGeneratorInterface::ABSOLUTE_URL)];
        }
        $liens[] = ['hreflang' => 'x-default', 'url' => $this->urlPour(Langue::parDefaut(), UrlGeneratorInterface::ABSOLUTE_URL)];

        return $liens;
    }

    private function estPrivee(string $route): bool
    {
        if (\in_array($route, self::ROUTES_PRIVEES, true)) {
            return true;
        }
        foreach (self::PREFIXES_PRIVES as $prefixe) {
            if (str_starts_with($route, $prefixe)) {
                return true;
            }
        }

        return false;
    }

    private function urlPour(Langue $langue, int $type): string
    {
        $requete = $this->requestStack->getCurrentRequest();
        $route = $requete?->attributes->get('_route');

        if (null !== $requete && \is_string($route)) {
            $parametres = $requete->attributes->get('_route_params', []);
            $parametres = \is_array($parametres) ? $parametres : [];
            // Les clés commençant par « _ » sont techniques ; seule la liste blanche de la chaîne de requête est conservée.
            $parametres = array_filter($parametres, static fn (int|string $cle): bool => !str_starts_with((string) $cle, '_'), \ARRAY_FILTER_USE_KEY);
            $requeteAutorisee = array_filter(
                $requete->query->all(),
                static fn (int|string $cle): bool => \in_array($cle, self::PARAMETRES_DE_REQUETE_AUTORISES, true),
                \ARRAY_FILTER_USE_KEY,
            );
            $parametres = [...$requeteAutorisee, ...$parametres, '_locale' => $langue->value];

            try {
                $url = $this->urlGenerator->generate($route, $parametres, $type);
                // En prod (`strict_requirements: null`), un échec peut donner '' sans exception.
                if ('' !== $url) {
                    return $url;
                }
            } catch (RoutingException) {
                // Repli ci-dessous : l'accueil de la langue.
            }
        }

        return $this->urlGenerator->generate('app_catalogue', ['_locale' => $langue->value], $type);
    }
}
