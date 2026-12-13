<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\OrderRepository;
use App\Service\EmailVerifier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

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
        #[Target('verification_email')]
        private readonly RateLimiterFactoryInterface $verificationEmailLimiter,
        private readonly TranslatorInterface $translator,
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
            $this->addFlash('error', $this->translator->trans('compte.flash.requete_invalide'));

            return $this->redirectToRoute('app_compte');
        }

        if ($user->isVerified()) {
            $this->addFlash('info', $this->translator->trans('compte.flash.deja_confirmee'));

            return $this->redirectToRoute('app_compte');
        }

        if (!$this->verificationEmailLimiter->create($user->getId()->toRfc4122())->consume(1)->isAccepted()) {
            $this->addFlash('error', $this->translator->trans('compte.flash.trop_de_demandes'));

            return $this->redirectToRoute('app_compte');
        }

        $this->emailVerifier->sendVerification($user);
        $this->addFlash('success', $this->translator->trans('compte.flash.email_renvoye'));

        return $this->redirectToRoute('app_compte');
    }
}
