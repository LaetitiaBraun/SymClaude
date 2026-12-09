<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Exception\EmailDejaUtiliseException;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Création d'un compte client : hachage du mot de passe, enregistrement, email de vérification.
 */
final class RegistrationService
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly EmailVerifier $emailVerifier,
        private readonly UserRepository $users,
        private readonly EnvoyeurEmail $envoyeur,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Point d'entrée de l'inscription, sans divulguer l'existence d'un compte : adresse libre, le compte est
     * créé et l'email de confirmation envoyé ; adresse prise (y compris par une inscription concurrente),
     * aucun compte n'est créé et le titulaire reçoit un email informatif. L'appelant répond de la même façon.
     */
    public function inscrire(RegistrationData $data): void
    {
        $email = mb_strtolower(trim((string) $data->email));

        if (null === $this->users->findOneBy(['email' => $email])) {
            try {
                $this->register($data);

                return;
            } catch (EmailDejaUtiliseException) {
                // Course : le compte vient d'être créé par une autre requête, même traitement qu'une adresse prise.
                // (L'EntityManager est fermé par l'échec du flush : on n'y retouche pas.)
            }
        } else {
            // Égalise le temps de réponse avec la création (coût du hachage), pour ne rien laisser deviner.
            $this->passwordHasher->hashPassword(new User(), (string) $data->plainPassword);
        }

        $this->notifierTentative($email);
    }

    private function notifierTentative(string $adresse): void
    {
        $message = (new TemplatedEmail())
            ->to($adresse)
            ->subject($this->translator->trans('adresse_existante.sujet', [], 'emails'))
            ->htmlTemplate('emails/inscription_adresse_existante.html.twig')
            ->textTemplate('emails/inscription_adresse_existante.txt.twig');

        $this->envoyeur->envoyer($message);
    }

    /**
     * @throws EmailDejaUtiliseException adresse prise entre la validation et l'enregistrement (course)
     */
    public function register(RegistrationData $data): User
    {
        $user = (new User())->setEmail((string) $data->email);
        $user->setPassword($this->passwordHasher->hashPassword($user, (string) $data->plainPassword));

        $this->entityManager->persist($user);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new EmailDejaUtiliseException($exception);
        }

        // Le compte existe même si l'envoi échoue : l'utilisatrice peut redemander l'email depuis « Mon compte ».
        $this->emailVerifier->sendVerification($user);

        return $user;
    }
}
