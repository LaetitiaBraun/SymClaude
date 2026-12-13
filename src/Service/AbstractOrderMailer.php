<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Code commun des emails adressés à la cliente à propos d'une commande (ADR 0012 § 4).
 *
 * Le lien est construit sur `DEFAULT_URI` (et non sur l'hôte de la requête) pour rester identique en web, en
 * console et en Messenger. La langue vient de la commande (`Order::getLocale()`), jamais de la requête courante :
 * l'envoi peut avoir lieu hors requête. Sujet, URL (préfixe `/en` ou `/ja`) et corps sont donc produits dans un
 * `LocaleSwitcher::runWithLocale()` (ADR 0010 § 5).
 */
abstract class AbstractOrderMailer
{
    public function __construct(
        private readonly EnvoyeurEmail $envoyeur,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $defaultUri,
        private readonly TranslatorInterface $translator,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * @param string               $cleSujet clé du sujet dans le domaine `emails`
     * @param string               $gabarit  nom du gabarit sans extension (`emails/<gabarit>.html.twig` et `.txt.twig`)
     * @param array<string, mixed> $contexte variables supplémentaires pour les gabarits (jamais d'entité Doctrine
     *                                       autre que la commande : le corps est rendu avant l'envoi)
     */
    protected function envoyerEmail(Order $order, string $cleSujet, string $gabarit, array $contexte = []): void
    {
        $langue = $order->getLocale()->value;

        $this->localeSwitcher->runWithLocale($langue, function () use ($order, $langue, $cleSujet, $gabarit, $contexte): void {
            $path = $this->urlGenerator->generate('app_compte_commande', ['id' => $order->getId()->toRfc4122()]);

            $email = (new TemplatedEmail())
                ->to((string) $order->getUser()->getEmail())
                ->subject($this->translator->trans($cleSujet, [], 'emails'))
                ->htmlTemplate('emails/'.$gabarit.'.html.twig')
                ->textTemplate('emails/'.$gabarit.'.txt.twig')
                ->locale($langue)
                ->context($contexte + [
                    'order' => $order,
                    'orderUrl' => rtrim($this->defaultUri, '/').$path,
                ]);

            // Le corps est rendu dans l'envoyeur : il doit rester dans la langue de la commande.
            $this->envoyeur->envoyer($email);
        });
    }
}
