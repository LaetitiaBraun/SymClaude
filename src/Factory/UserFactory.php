<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Fabrique d'utilisateurs. Le mot de passe est toujours haché (jamais de clair en base).
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    /** Mot de passe en clair des comptes de DÉVELOPPEMENT uniquement (jamais en production). */
    public const DEV_PASSWORD = 'password';

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->userName().'@example.com',
            'roles' => [],
            // Le hash est calculé dans initialize() ; ce mot de passe est celui de dev.
            'password' => self::DEV_PASSWORD,
        ];
    }

    /**
     * Remplace le mot de passe fourni (en clair) par son hash avant l'enregistrement.
     */
    protected function initialize(): static
    {
        return $this->afterInstantiate(function (User $user): void {
            $user->setPassword($this->passwordHasher->hashPassword($user, (string) $user->getPassword()));
        });
    }

    /**
     * Compte administrateur (ROLE_ADMIN).
     */
    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }
}
