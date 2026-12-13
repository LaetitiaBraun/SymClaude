<?php

declare(strict_types=1);

namespace App\Controller;

use App\Csp\AssainisseurRapportCsp;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Collecte des rapports de violation de la CSP (ADR 0008, § 7) : route publique, sans session,
 * sans base de données et sans CSRF (le navigateur envoie les rapports sans cookies).
 */
#[AsController]
final class RapportCspController
{
    private const TAILLE_MAX = 8192; // 8 Kio

    public function __construct(
        private readonly AssainisseurRapportCsp $assainisseur,
        #[Target('rapport_csp')]
        private readonly RateLimiterFactoryInterface $rapportCspLimiter,
        #[Autowire(service: 'monolog.logger.csp')]
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/csp-rapport', name: 'app_rapport_csp', methods: ['POST'], stateless: true)]
    public function __invoke(Request $request): Response
    {
        $taille = $request->headers->get('Content-Length');
        if (null !== $taille && (int) $taille > self::TAILLE_MAX) {
            return new Response('', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        // Au-delà de la limite : réponse 204 sans journaliser (inutile de signaler le dépassement).
        if (!$this->rapportCspLimiter->create($request->getClientIp() ?? 'inconnue')->consume()->isAccepted()) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $corps = $request->getContent();
        if (\strlen($corps) > self::TAILLE_MAX) {
            return new Response('', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $rapport = $this->assainisseur->assainir(json_decode($corps, true));
        if (null !== $rapport) {
            $this->logger->warning('Violation de la politique de sécurité du contenu.', $rapport);
        }

        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
