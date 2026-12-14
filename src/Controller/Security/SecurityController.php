<?php

declare(strict_types=1);

namespace App\Controller\Security;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Connexion et déconnexion. L'authentification elle-même est faite par le pare-feu (`form_login`).
 */
final class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'app_connexion', methods: ['GET', 'POST'])]
    public function connexion(AuthenticationUtils $authenticationUtils, Request $request): Response
    {
        // Une cliente reconnue seulement par cookie « se souvenir de moi » doit pouvoir se reconnecter
        // (valider une commande, payer) : le formulaire ne lui est caché que si elle est pleinement connectée.
        if ($this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('app_compte');
        }

        return $this->render('security/connexion.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'retour' => self::retourLocal($request->query->get('_target_path')),
        ]);
    }

    /**
     * Jamais exécutée : la requête est interceptée par le pare-feu (clé `logout`).
     */
    #[Route('/deconnexion', name: 'app_deconnexion', methods: ['POST'])]
    public function deconnexion(): never
    {
        throw new \LogicException('Cette méthode est interceptée par la clé « logout » du pare-feu.');
    }

    /**
     * Page de retour demandée par un lien (ex. « Reconnectez-vous pour annuler ») : chemin local seulement,
     * jamais une URL absolue ni `//hote` (redirection ouverte).
     */
    private static function retourLocal(mixed $chemin): ?string
    {
        return \is_string($chemin) && 1 === preg_match('#^/(?![/\\\\])[A-Za-z0-9/_\-.]*\z#', $chemin) ? $chemin : null;
    }
}
