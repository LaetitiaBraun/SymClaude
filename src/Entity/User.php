<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compte client ou administrateur.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[ORM\UniqueConstraint(name: 'UNIQ_APP_USER_EMAIL', columns: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'Cette adresse email est déjà utilisée.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /**
     * UUIDv7 immuable par encapsulation (aucun setter). Pas de `readonly` : Doctrine
     * réécrit l'identifiant en initialisant un objet paresseux natif (ADR 0001, amendement).
     */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    /**
     * @var list<string> Rôles stockés (ROLE_USER n'est jamais stocké, il est ajouté par getRoles()).
     */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    /**
     * Hash du mot de passe uniquement, jamais le mot de passe en clair.
     */
    #[ORM\Column(length: 255)]
    private ?string $password = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    // Immuable par encapsulation (aucun setter). Pas de `readonly` : voir ADR 0005.
    private \DateTimeImmutable $createdAt;

    /**
     * Adresse email confirmée par le lien signé envoyé à l'inscription.
     * Un compte non vérifié ne pourra pas passer commande (contrôle au checkout, étape 9).
     */
    #[ORM\Column(name: 'is_verified', options: ['default' => false])]
    private bool $isVerified = false;

    public function __construct()
    {
        $this->id = new UuidV7();
        $this->createdAt = Clock::get()->now();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    /**
     * Identifiant unique de connexion : l'email.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * @see UserInterface
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // Tout utilisateur a au moins ROLE_USER.
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function isAdministrateur(): bool
    {
        return \in_array('ROLE_ADMIN', $this->roles, true);
    }

    public function accorderRoleAdministrateur(): static
    {
        if (!$this->isAdministrateur()) {
            $this->roles[] = 'ROLE_ADMIN';
        }

        return $this;
    }

    public function retirerRoleAdministrateur(): static
    {
        $this->roles = array_values(array_filter($this->roles, static fn (string $r): bool => 'ROLE_ADMIN' !== $r));

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    /**
     * Seule transition possible : on ne « dé-vérifie » jamais un compte. Méthode métier plutôt
     * qu'un setter booléen, pour que le code appelant exprime l'intention.
     */
    public function markAsVerified(): static
    {
        $this->isVerified = true;

        return $this;
    }

    /**
     * Évite que la session contienne le vrai hash du mot de passe (CRC32C, depuis Symfony 7.3).
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', (string) $this->password);

        return $data;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // @deprecated, to be removed when upgrading to Symfony 8
    }
}
