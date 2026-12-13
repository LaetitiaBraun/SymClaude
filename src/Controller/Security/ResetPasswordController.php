<?php

declare(strict_types=1);

namespace App\Controller\Security;

use App\Dto\NewPasswordData;
use App\Dto\PasswordResetRequestData;
use App\Form\NewPasswordFormType;
use App\Form\PasswordResetRequestFormType;
use App\Service\PasswordResetService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;

#[Route('/mot-de-passe-oublie')]
final class ResetPasswordController extends AbstractController
{
    use ResetPasswordControllerTrait;

    public function __construct(
        private readonly PasswordResetService $passwordReset,
        #[Autowire(service: 'limiter.mot_de_passe_oublie')]
        #[Target('mot_de_passe_oublie')]
        private readonly RateLimiterFactoryInterface $motDePasseOublieLimiter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Demande du lien. La réponse est identique que l'adresse existe ou non (anti-énumération).
     */
    #[Route('', name: 'app_mot_de_passe_oublie', methods: ['GET', 'POST'])]
    public function demande(Request $request): Response
    {
        $form = $this->createForm(PasswordResetRequestFormType::class, new PasswordResetRequestData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Limite par IP, indépendante de l'email saisi : ne révèle rien sur l'existence d'un compte.
            if (!$this->motDePasseOublieLimiter->create($request->getClientIp() ?? 'inconnue')->consume(1)->isAccepted()) {
                $this->addFlash('error', $this->translator->trans('mot_de_passe.flash.trop_de_demandes'));

                return $this->render('reset_password/demande.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            $this->passwordReset->requestReset((string) $form->getData()->email);

            return $this->redirectToRoute('app_mot_de_passe_oublie_confirmation');
        }

        return $this->render('reset_password/demande.html.twig', ['form' => $form]);
    }

    #[Route('/email-envoye', name: 'app_mot_de_passe_oublie_confirmation', methods: ['GET'])]
    public function confirmation(): Response
    {
        return $this->render('reset_password/confirmation.html.twig');
    }

    /**
     * Le jeton arrive dans l'URL, est rangé en session puis retiré de l'URL (il ne reste pas dans
     * l'historique ni dans l'en-tête Referer). Le formulaire est ensuite servi sans jeton visible.
     */
    #[Route('/reinitialiser/{token}', name: 'app_mot_de_passe_reinitialiser', methods: ['GET', 'POST'])]
    public function reinitialiser(Request $request, ?string $token = null): Response
    {
        if (null !== $token) {
            $this->storeTokenInSession($token);

            return $this->redirectToRoute('app_mot_de_passe_reinitialiser');
        }

        $token = $this->getTokenFromSession();
        if (null === $token) {
            $this->addFlash('error', $this->translator->trans('mot_de_passe.flash.lien_introuvable'));

            return $this->redirectToRoute('app_mot_de_passe_oublie');
        }

        try {
            $this->passwordReset->validateToken($token);
        } catch (ResetPasswordExceptionInterface) {
            $this->cleanSessionAfterReset();
            $this->addFlash('error', $this->translator->trans('mot_de_passe.flash.lien_invalide'));

            return $this->redirectToRoute('app_mot_de_passe_oublie');
        }

        $form = $this->createForm(NewPasswordFormType::class, new NewPasswordData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->passwordReset->reset($token, (string) $form->getData()->plainPassword);
            } catch (ResetPasswordExceptionInterface) {
                $this->cleanSessionAfterReset();
                $this->addFlash('error', $this->translator->trans('mot_de_passe.flash.lien_invalide'));

                return $this->redirectToRoute('app_mot_de_passe_oublie');
            }

            $this->cleanSessionAfterReset();
            $this->addFlash('success', $this->translator->trans('mot_de_passe.flash.modifie'));

            return $this->redirectToRoute('app_connexion');
        }

        return $this->render('reset_password/reinitialiser.html.twig', ['form' => $form]);
    }
}
