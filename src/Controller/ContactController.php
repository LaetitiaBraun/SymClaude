<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ContactData;
use App\Enum\Langue;
use App\Form\ContactFormType;
use App\Service\ContactMailer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ContactController extends AbstractController
{
    public function __construct(
        private readonly ContactMailer $mailer,
        #[Target('contact')]
        private readonly RateLimiterFactoryInterface $contactLimiter,
        #[Target('contact_tentatives')]
        private readonly RateLimiterFactoryInterface $tentativesLimiter,
        #[Target('contact_global')]
        private readonly RateLimiterFactoryInterface $globalLimiter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/contact', name: 'app_contact', methods: ['GET', 'POST'])]
    public function contact(Request $request): Response
    {
        $donnees = new ContactData();
        // Adresse préremplie pour une personne connectée (identifiant = email) ; modifiable.
        $donnees->email = $this->getUser()?->getUserIdentifier();

        $form = $this->createForm(ContactFormType::class, $donnees);

        if (!$request->isMethod('POST')) {
            return $this->render('contact/contact.html.twig', ['form' => $form]);
        }

        $ip = $request->getClientIp() ?? 'inconnue';

        // Toute soumission compte, valide ou non, pot de miel compris, et avant la lecture du formulaire :
        // au-delà de la limite, la saisie n'est ni lue, ni validée, ni réaffichée (formulaire neuf).
        if (!$this->tentativesLimiter->create($ip)->consume(1)->isAccepted()) {
            return $this->limiteAtteinte($form);
        }

        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->render('contact/contact.html.twig', ['form' => $form]);
        }

        // Pot de miel rempli : réponse identique à un succès, sans rien envoyer.
        if ('' !== trim((string) $form->get(ContactFormType::CHAMP_PIEGE)->getData())) {
            return $this->succes();
        }

        if ($form->isValid()) {
            // Limite par IP, puis limite globale (clé fixe) juste avant l'envoi : même réponse 429 dans les deux cas.
            if (!$this->contactLimiter->create($ip)->consume(1)->isAccepted()
                || !$this->globalLimiter->create('contact_global')->consume(1)->isAccepted()) {
                return $this->limiteAtteinte($form);
            }

            if (!$this->mailer->envoyer($donnees, Langue::depuisCode($request->getLocale()))) {
                $this->addFlash('error', $this->translator->trans('contact.flash.echec'));

                return $this->render('contact/contact.html.twig', ['form' => $form], new Response(status: Response::HTTP_SERVICE_UNAVAILABLE));
            }

            return $this->succes();
        }

        return $this->render('contact/contact.html.twig', ['form' => $form]);
    }

    private function succes(): Response
    {
        $this->addFlash('success', $this->translator->trans('contact.flash.envoye'));

        return $this->redirectToRoute('app_contact', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<ContactData> $form
     */
    private function limiteAtteinte(FormInterface $form): Response
    {
        $this->addFlash('error', $this->translator->trans('contact.flash.trop_de_tentatives'));

        return $this->render('contact/contact.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
    }
}
