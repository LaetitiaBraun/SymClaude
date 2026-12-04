<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Enum\ResultatAdministrationCompte;
use App\Factory\UserFactory;
use App\Service\Admin\AdministrationComptes;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(AdministrationComptes::class)]
final class AdministrationComptesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function service(): AdministrationComptes
    {
        return self::getContainer()->get(AdministrationComptes::class);
    }

    private function nombreDAdministrateurs(): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne("SELECT COUNT(*) FROM app_user WHERE JSON_CONTAINS(roles, '\"ROLE_ADMIN\"')");
    }

    #[Test]
    public function leRetraitDuDernierAdministrateurParUnAutreEstRefuse(): void
    {
        // Deux administrateurs : le premier retrait réussit, le second (qui viserait le dernier) est refusé.
        $a = UserFactory::new()->admin()->create();
        $b = UserFactory::new()->admin()->create();

        self::assertSame(ResultatAdministrationCompte::Effectue, $this->service()->retirerRoleAdministrateur($a, $b));
        self::assertSame(ResultatAdministrationCompte::DernierAdministrateur, $this->service()->retirerRoleAdministrateur($b, $a));

        self::assertSame(1, $this->nombreDAdministrateurs());
    }

    #[Test]
    public function desRetraitsSequentielsNeLaissentJamaisZeroAdministrateur(): void
    {
        $admins = UserFactory::new()->admin()->many(4)->create();
        $acteur = UserFactory::new()->admin()->create();

        foreach ($admins as $cible) {
            $this->service()->retirerRoleAdministrateur($acteur, $cible);
            self::assertGreaterThanOrEqual(1, $this->nombreDAdministrateurs());
        }
        // L'acteur est maintenant le seul : plus personne ne peut le retirer.
        $dernier = UserFactory::new()->admin()->create();
        self::assertSame(ResultatAdministrationCompte::Effectue, $this->service()->retirerRoleAdministrateur($acteur, $dernier));
        self::assertSame(ResultatAdministrationCompte::DernierAdministrateur, $this->service()->retirerRoleAdministrateur($dernier, $acteur));
        self::assertSame(1, $this->nombreDAdministrateurs());
    }

    #[Test]
    public function lAutoRetrogradationEstRefuseeMemeAvecPlusieursAdministrateurs(): void
    {
        $a = UserFactory::new()->admin()->create();
        UserFactory::new()->admin()->create();

        self::assertSame(ResultatAdministrationCompte::AutoRetrogradation, $this->service()->retirerRoleAdministrateur($a, $a));
        self::assertSame(2, $this->nombreDAdministrateurs());
    }

    #[Test]
    public function retirerLeRoleDUnCompteQuiNEstPasAdministrateurEstSansEffet(): void
    {
        $a = UserFactory::new()->admin()->create();
        $client = UserFactory::createOne();

        self::assertSame(ResultatAdministrationCompte::DejaDansCetEtat, $this->service()->retirerRoleAdministrateur($a, $client));
        self::assertSame(1, $this->nombreDAdministrateurs());
    }

    #[Test]
    public function accorderExigeUnEmailVerifieEtEstIdempotent(): void
    {
        $a = UserFactory::new()->admin()->create();
        $nonVerifie = UserFactory::new()->unverified()->create();
        $verifie = UserFactory::createOne();

        self::assertSame(ResultatAdministrationCompte::EmailNonVerifie, $this->service()->accorderRoleAdministrateur($a, $nonVerifie));
        self::assertSame(ResultatAdministrationCompte::Effectue, $this->service()->accorderRoleAdministrateur($a, $verifie));
        self::assertSame(ResultatAdministrationCompte::DejaDansCetEtat, $this->service()->accorderRoleAdministrateur($a, $verifie));
        self::assertSame(2, $this->nombreDAdministrateurs());
    }

    #[Test]
    public function marquerVerifieEstASensUnique(): void
    {
        $a = UserFactory::new()->admin()->create();
        $cible = UserFactory::new()->unverified()->create();

        self::assertSame(ResultatAdministrationCompte::Effectue, $this->service()->marquerEmailVerifie($a, $cible));
        self::assertSame(ResultatAdministrationCompte::DejaDansCetEtat, $this->service()->marquerEmailVerifie($a, $cible));
        self::assertTrue($cible->isVerified());
    }

    #[Test]
    public function lEtatPerimeEnMemoireNeFaitPasPerdreUnAdministrateurDejaRetire(): void
    {
        $a = UserFactory::new()->admin()->create();
        $b = UserFactory::new()->admin()->create();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        // Retrait concurrent en SQL : la copie de $b en mémoire croit encore qu'il est administrateur.
        $em->getConnection()->executeStatement('UPDATE app_user SET roles = :r WHERE id = :id', ['r' => '[]', 'id' => $b->getId()->toBinary()]);

        self::assertSame(ResultatAdministrationCompte::DejaDansCetEtat, $this->service()->retirerRoleAdministrateur($a, $b));
        self::assertTrue($a->isAdministrateur());
        self::assertSame(1, $this->nombreDAdministrateurs());
    }
}
