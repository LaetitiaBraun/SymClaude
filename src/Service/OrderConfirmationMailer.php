<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Email de confirmation d'une commande payée. Les lignes viennent du snapshot de la commande.
 * Le lien est construit sur `DEFAULT_URI` (et non sur l'hôte de la requête) pour rester identique
 * en web, en console et en Messenger.
 */
class OrderConfirmationMailer
{
    public function __construct(
        private readonly EnvoyeurEmail $envoyeur,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $defaultUri,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function send(Order $order): void
    {
        $path = $this->urlGenerator->generate('app_compte_commande', ['id' => $order->getId()->toRfc4122()]);

        $email = (new TemplatedEmail())
            ->to((string) $order->getUser()->getEmail())
            ->subject($this->translator->trans('commande_confirmation.sujet', [], 'emails'))
            ->htmlTemplate('emails/commande_confirmation.html.twig')
            ->textTemplate('emails/commande_confirmation.txt.twig')
            ->context([
                'order' => $order,
                'orderUrl' => rtrim($this->defaultUri, '/').$path,
            ]);

        $this->envoyeur->envoyer($email);
    }
}
