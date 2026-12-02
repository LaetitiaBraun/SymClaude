<?php

declare(strict_types=1);

namespace App\Controller\Security;

use App\Dto\RegistrationData;
use App\Form\RegistrationFormType;
use App\Exception\EmailDejaUtiliseException;
use App\Service\EmailVerifier;
use App\Service\RegistrationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\VerifyEmail\Exception\ExpiredSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly RegistrationService $registration,
        private readonly EmailVerifier $emailVerifier,
        #[Autowire(service: 'limiter.inscription')]
        private readonly RateLimiterFactory $inscriptionLimiter,
    ) {
    }

    #[Route('/inscription', name: 'app_inscription', methods: ['GET', 'POST'])]
    public function inscription(Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_compte');
        }

        $form = $this->createForm(RegistrationFormType::class, new RegistrationData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->inscriptionLimiter->create($request->getClientIp() ?? 'inconnue')->consume(1)->isAccepted()) {
                $this->addFlash('error', 'Trop de tentatives d’inscription. Réessayez plus tard.');

                return $this->render('registration/inscription.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            try {
                $this->registration->register($form->getData());
            } catch (EmailDejaUtiliseException $exception) {
                $form->get('email')->addError(new FormError($exception->getMessage()));

                return $this->render('registration/inscription.html.twig', ['form' => $form], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $this->addFlash('success', 'Votre compte est créé. Un email de confirmation vient de vous être envoyé : cliquez sur le lien qu\'il contient pour valider votre adresse, puis connectez-vous.');

            return $this->redirectToRoute('app_connexion');
        }

        return $this->render('registration/inscription.html.twig', ['form' => $form]);
    }

    /**
     * Lien signé reçu par email. Accessible sans être connecté : le compte est identifié par `id`,
     * la signature, l'expiration et l'adresse sont contrôlées par le service.
     */
    #[Route('/inscription/verifier', name: 'app_inscription_verifier', methods: ['GET'])]
    public function verifier(Request $request): Response
    {
        try {
            $this->emailVerifier->verifyFromRequest($request);
        } catch (VerifyEmailExceptionInterface $exception) {
            $this->addFlash('error', $exception instanceof ExpiredSignatureException
                ? 'Ce lien de confirmation a expiré. Connectez-vous pour en demander un nouveau depuis « Mon compte ».'
                : 'Ce lien de confirmation est invalide. Connectez-vous pour en demander un nouveau depuis « Mon compte ».');

            return $this->redirectToRoute($this->getUser() ? 'app_compte' : 'app_connexion');
        }

        $this->addFlash('success', 'Votre adresse email est confirmée. Vous pouvez désormais commander.');

        return $this->redirectToRoute($this->getUser() ? 'app_compte' : 'app_connexion');
    }
}
