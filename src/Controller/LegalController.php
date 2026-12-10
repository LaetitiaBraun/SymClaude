<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\Langue;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages d'information légale, publiques et sans session. Les coordonnées de l'éditrice et de l'hébergeur
 * viennent des variables globales Twig (config/packages/twig.yaml), alimentées par les paramètres de services.yaml.
 * Un gabarit par langue (`legal/<page>.<fr|en|ja>.html.twig`, ADR 0010 § 5) : la prose juridique n'est pas découpée en clés.
 */
final class LegalController extends AbstractController
{
    #[Route('/mentions-legales', name: 'app_mentions_legales', methods: ['GET'])]
    public function mentionsLegales(Request $request): Response
    {
        return $this->render(self::gabarit('mentions_legales', $request));
    }

    #[Route('/donnees-personnelles', name: 'app_donnees_personnelles', methods: ['GET'])]
    public function donneesPersonnelles(Request $request): Response
    {
        return $this->render(self::gabarit('donnees_personnelles', $request));
    }

    /** Gabarit de la langue de la requête ; le français pour une locale inconnue. */
    private static function gabarit(string $page, Request $request): string
    {
        return \sprintf('legal/%s.%s.html.twig', $page, Langue::depuisCode($request->getLocale())->value);
    }
}
