<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\OrderRepository;
use App\Service\EmailVerifier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Espace « Mon compte » (réservé à ROLE_USER par `access_control` : `^/compte`).
 */
#[Route('/compte')]
final class AccountController extends AbstractController
{
    public function __construct(
        private readonly EmailVerifier $emailVerifier,
        private readonly OrderRepository $orders,
        #[Autowire(service: 'limiter.verification_email')]
        private readonly RateLimiterFactory $verificationEmailLimiter,
    ) {
    }

    #[Route('', name: 'app_compte', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('account/index.html.twig', [
            'user' => $user,
            'orders' => $this->orders->findLatestForUser($user),
        ]);
    }

    #[Route('/verification/renvoyer', name: 'app_compte_renvoyer_verification', methods: ['POST'])]
    public function renvoyerVerification(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('renvoyer_verification', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Requête invalide, veuillez réessayer.');

            return $this->redirectToRoute('app_compte');
        }

        if ($user->isVerified()) {
            $this->addFlash('info', 'Votre adresse email est déjà confirmée.');

            return $this->redirectToRoute('app_compte');
        }

        if (!$this->verificationEmailLimiter->create($user->getId()->toRfc4122())->consume(1)->isAccepted()) {
            $this->addFlash('error', 'Trop de demandes d’email de confirmation. Réessayez dans une heure.');

            return $this->redirectToRoute('app_compte');
        }

        $this->emailVerifier->sendVerification($user);
        $this->addFlash('success', 'Un nouvel email de confirmation vient de vous être envoyé.');

        return $this->redirectToRoute('app_compte');
    }
}
