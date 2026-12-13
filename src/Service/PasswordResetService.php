<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\TooManyPasswordRequestsException;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Réinitialisation du mot de passe par lien à usage unique.
 */
final class PasswordResetService
{
    public function __construct(
        private readonly ResetPasswordHelperInterface $resetPasswordHelper,
        private readonly UserRepository $users,
        private readonly EnvoyeurEmail $envoyeur,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Envoie le lien si l'adresse correspond à un compte. Ne renvoie rien et ne lève rien dans tous
     * les cas (compte inconnu, demande trop rapprochée) : l'appelant ne doit pas pouvoir deviner
     * si une adresse est inscrite.
     */
    public function requestReset(string $email): void
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (null === $user) {
            return;
        }

        try {
            $token = $this->resetPasswordHelper->generateResetToken($user);
        } catch (TooManyPasswordRequestsException) {
            // Une demande est déjà en cours (limite d'1 h) : silence côté utilisatrice, trace côté serveur.
            $this->logger->info('Demande de réinitialisation ignorée (limite de fréquence).', ['user' => (string) $user->getId()]);

            return;
        } catch (ResetPasswordExceptionInterface $exception) {
            $this->logger->warning('Impossible de générer le jeton de réinitialisation.', ['exception' => $exception::class]);

            return;
        }

        $this->envoyeur->envoyer(
            (new TemplatedEmail())
                ->to((string) $user->getEmail())
                ->subject($this->translator->trans('reset_password.sujet', [], 'emails'))
                ->htmlTemplate('emails/reset_password.html.twig')
                ->textTemplate('emails/reset_password.txt.twig')
                ->context(['resetToken' => $token]),
        );
    }

    /**
     * Vérifie un jeton et renvoie le compte concerné.
     *
     * @throws ResetPasswordExceptionInterface jeton invalide ou expiré
     */
    public function validateToken(string $token): User
    {
        $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        \assert($user instanceof User);

        return $user;
    }

    /**
     * Change le mot de passe et invalide le jeton (usage unique).
     *
     * @throws ResetPasswordExceptionInterface jeton invalide ou expiré
     */
    public function reset(string $token, string $plainPassword): User
    {
        $user = $this->validateToken($token);

        // Une seule transaction : si le changement de mot de passe échoue, le jeton n'est pas consommé.
        // removeResetRequest() exécute un DELETE DQL immédiat (sans flush) : on l'appelle après le flush.
        $this->entityManager->wrapInTransaction(function () use ($user, $token, $plainPassword): void {
            $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
            $this->entityManager->flush();
            $this->resetPasswordHelper->removeResetRequest($token);
        });

        return $user;
    }
}
