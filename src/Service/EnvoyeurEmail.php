<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\BodyRendererInterface;

/**
 * Point d'envoi unique des emails de l'application (ADR 0009, § 6).
 *
 * En production, `SendEmailMessage` est mis en file (`async`) puis envoyé par le worker, hors de la requête et
 * de la transaction. Un `TemplatedEmail` non rendu embarque son contexte Twig dans le message sérialisé : une
 * entité Doctrine (objet paresseux) s'y sérialiserait mal, ou en version périmée. On rend donc le corps
 * **avant** l'envoi : `BodyRenderer::render()` appelle `markAsRendered()`, qui supprime les gabarits et vide le
 * contexte. Le message en file ne contient plus que des textes (corps, en-têtes), sans aucune entité.
 */
class EnvoyeurEmail
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly BodyRendererInterface $bodyRenderer,
    ) {
    }

    public function envoyer(TemplatedEmail $email): void
    {
        $this->bodyRenderer->render($email);

        $this->mailer->send($email);
    }
}
