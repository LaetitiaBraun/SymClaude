<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\InvalidSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Envoi et validation du lien signé de confirmation d'adresse email.
 * Le lien porte l'identifiant du compte (paramètre `id`) : il fonctionne sans être connecté.
 */
final class EmailVerifier
{
    public const ROUTE = 'app_inscription_verifier';

    public function __construct(
        private readonly VerifyEmailHelperInterface $verifyEmailHelper,
        private readonly EnvoyeurEmail $envoyeur,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function sendVerification(User $user): void
    {
        $id = (string) $user->getId();
        $signature = $this->verifyEmailHelper->generateSignature(self::ROUTE, $id, (string) $user->getEmail(), ['id' => $id]);

        $email = (new TemplatedEmail())
            ->to((string) $user->getEmail())
            ->subject($this->translator->trans('verification.sujet', [], 'emails'))
            ->htmlTemplate('emails/verification.html.twig')
            ->textTemplate('emails/verification.txt.twig')
            ->context([
                'signedUrl' => $signature->getSignedUrl(),
                'expiresAt' => $signature->getExpiresAt(),
            ]);

        $this->envoyeur->envoyer($email);
    }

    /**
     * Valide le lien signé de la requête et marque le compte comme vérifié.
     *
     * @throws VerifyEmailExceptionInterface lien invalide, expiré ou ne correspondant plus à l'adresse
     */
    public function verifyFromRequest(Request $request): User
    {
        $id = $request->query->getString('id');
        // Un identifiant mal formé ou inconnu est traité comme un lien invalide (pas de 404 informatif).
        $user = Uuid::isValid($id) ? $this->users->find(Uuid::fromString($id)) : null;
        if (null === $user) {
            throw new InvalidSignatureException();
        }

        $this->verifyEmailHelper->validateEmailConfirmationFromRequest($request, (string) $user->getId(), (string) $user->getEmail());

        $user->markAsVerified();
        $this->entityManager->flush();

        return $user;
    }
}
