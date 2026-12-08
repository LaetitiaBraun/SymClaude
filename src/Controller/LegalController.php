<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages d'information légale, publiques et sans session. Les coordonnées de l'éditrice et de l'hébergeur
 * viennent des variables globales Twig (config/packages/twig.yaml), alimentées par les paramètres de services.yaml.
 */
final class LegalController extends AbstractController
{
    #[Route('/mentions-legales', name: 'app_mentions_legales', methods: ['GET'])]
    public function mentionsLegales(): Response
    {
        return $this->render('legal/mentions_legales.html.twig');
    }

    #[Route('/donnees-personnelles', name: 'app_donnees_personnelles', methods: ['GET'])]
    public function donneesPersonnelles(): Response
    {
        return $this->render('legal/donnees_personnelles.html.twig');
    }
}
