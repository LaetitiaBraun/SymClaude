<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Exception\EmailDejaUtiliseException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Création d'un compte client : hachage du mot de passe, enregistrement, email de vérification.
 */
final class RegistrationService
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly EmailVerifier $emailVerifier,
    ) {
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
