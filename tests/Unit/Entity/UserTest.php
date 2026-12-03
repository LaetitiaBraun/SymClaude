<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(User::class)]
final class UserTest extends TestCase
{
    #[Test]
    public function lEmailEstNormaliseEnMinusculesSansEspaces(): void
    {
        $utilisateur = (new User())->setEmail("  Jean.DUPONT@Exemple.FR \n");

        self::assertSame('jean.dupont@exemple.fr', $utilisateur->getEmail(), 'Email normalisé attendu.');
    }

    #[Test]
    public function roleUserToujoursPresentEtNonDuplique(): void
    {
        $utilisateur = new User();
        self::assertSame(['ROLE_USER'], $utilisateur->getRoles(), 'ROLE_USER par défaut.');

        $utilisateur->setRoles(['ROLE_ADMIN', 'ROLE_USER', 'ROLE_ADMIN']);
        $roles = $utilisateur->getRoles();

        self::assertContains('ROLE_USER', $roles);
        self::assertContains('ROLE_ADMIN', $roles);
        self::assertCount(2, $roles, 'Aucun rôle ne doit être dupliqué.');
    }

    #[Test]
    public function getUserIdentifierRenvoieLEmail(): void
    {
        $utilisateur = (new User())->setEmail('a@b.fr');

        self::assertSame('a@b.fr', $utilisateur->getUserIdentifier());
    }
}
