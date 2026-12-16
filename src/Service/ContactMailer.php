<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ContactData;
use App\Enum\Langue;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Transmet un message du formulaire de contact à l'éditrice, par email seulement : le message n'est pas conservé
 * en base au-delà de son envoi. En production, l'envoi passe par la file Messenger du site (table
 * `messenger_messages`) : le message y transite le temps de son envoi, et n'y reste, en cas d'échec, que
 * jusqu'à la purge des messages en échec (30 jours, `app:messenger:purger-echecs`).
 *
 * L'email est rédigé en français, quelle que soit la langue de la page : l'éditrice est francophone. L'expéditeur
 * (`From`) reste celui du site ; l'adresse de la visiteuse n'est que dans `Reply-To`. Aucun accusé de réception
 * n'est envoyé à la visiteuse : le formulaire ne peut pas servir de relais de spam.
 */
class ContactMailer
{
    public function __construct(
        private readonly EnvoyeurEmail $envoyeur,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.editrice.email%')]
        private readonly string $destinataire,
    ) {
    }

    /**
     * @return bool faux si l'envoi a échoué (journalisé sans donnée personnelle) : l'appelant ne doit pas annoncer un succès
     */
    public function envoyer(ContactData $donnees, Langue $langue): bool
    {
        $sujet = $donnees->sujet;
        if (null === $sujet || null === $donnees->nom || null === $donnees->email || null === $donnees->message) {
            throw new \LogicException('Le message de contact doit être validé avant l\'envoi.');
        }

        try {
            $email = (new TemplatedEmail())
                ->to($this->destinataire)
                ->replyTo(new Address($donnees->email, $donnees->nom))
                ->subject($this->translator->trans('contact.objet', ['sujet' => $sujet->trans($this->translator, Langue::parDefaut()->value)], 'emails', Langue::parDefaut()->value))
                ->htmlTemplate('emails/contact.html.twig')
                ->textTemplate('emails/contact.txt.twig')
                ->locale(Langue::parDefaut()->value)
                ->context([
                    'nom' => $donnees->nom,
                    'adresse' => $donnees->email,
                    'sujetLibelle' => $sujet->trans($this->translator, Langue::parDefaut()->value),
                    'message' => $donnees->message,
                    'langueVisiteuse' => $langue->value,
                ]);

            $this->envoyeur->envoyer($email);
        } catch (\Throwable $e) {
            // Jamais l'exception ni son message (adresse email possible), ni le contenu du formulaire.
            $this->logger->error('Échec de l\'envoi d\'un message du formulaire de contact.', ['exception' => $e::class]);

            return false;
        }

        return true;
    }
}
