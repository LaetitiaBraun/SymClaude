<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\User;
use App\Exception\CreationAdministrateurException;
use App\Repository\UserRepository;
use App\Validator\MotDePasseRobuste;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Création en console du premier administrateur (ADR 0009) : compte `ROLE_ADMIN` à l'email vérifié
 * (ADR 0007 : le rôle est réservé aux comptes vérifiés). Aucun mot de passe connu à l'avance.
 */
class CreationAdministrateur
{
    private const LONGUEUR_ALEATOIRE = 28;

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly ValidatorInterface $validator,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Mot de passe fort tiré avec un générateur cryptographique : au moins une minuscule, une majuscule,
     * un chiffre et un symbole, mélangés.
     */
    public function genererMotDePasse(): string
    {
        $classes = ['abcdefghijkmnopqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!#$%&*+-=?@^_'];
        $tous = implode('', $classes);

        $caracteres = [];
        foreach ($classes as $classe) {
            $caracteres[] = $classe[random_int(0, \strlen($classe) - 1)];
        }
        while (\count($caracteres) < self::LONGUEUR_ALEATOIRE) {
            $caracteres[] = $tous[random_int(0, \strlen($tous) - 1)];
        }
        // Mélange de Fisher-Yates avec random_int (shuffle() n'est pas cryptographique).
        for ($i = \count($caracteres) - 1; $i > 0; --$i) {
            $j = random_int(0, $i);
            [$caracteres[$i], $caracteres[$j]] = [$caracteres[$j], $caracteres[$i]];
        }

        return implode('', $caracteres);
    }

    /**
     * @throws CreationAdministrateurException adresse invalide ou déjà utilisée, mot de passe refusé
     */
    public function creer(string $email, string $motDePasse): User
    {
        $email = mb_strtolower(trim($email));

        $violations = $this->validator->validate($email, [
            new Assert\NotBlank(message: 'Veuillez indiquer une adresse email.'),
            new Assert\Email(message: "Cette adresse email n'est pas valide."),
            new Assert\Length(max: 180),
        ]);
        $violations->addAll($this->validator->validate($motDePasse, new MotDePasseRobuste()));
        if (\count($violations) > 0) {
            $messages = [];
            foreach ($violations as $violation) {
                $messages[] = (string) $violation->getMessage();
            }

            throw new CreationAdministrateurException(implode(' ', $messages));
        }

        if (null !== $this->users->findOneBy(['email' => $email])) {
            throw new CreationAdministrateurException('Un compte existe déjà avec cette adresse : pour le promouvoir, utilisez le back-office.');
        }

        $user = (new User())->setEmail($email);
        $user->setPassword($this->passwordHasher->hashPassword($user, $motDePasse));
        $user->accorderRoleAdministrateur()->markAsVerified();

        $this->entityManager->persist($user);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new CreationAdministrateurException('Un compte existe déjà avec cette adresse : pour le promouvoir, utilisez le back-office.');
        }

        // Jamais l'email ni le mot de passe dans les journaux.
        $this->logger->info('Compte administrateur créé en console.', ['user' => $user->getId()->toRfc4122()]);

        return $user;
    }
}
