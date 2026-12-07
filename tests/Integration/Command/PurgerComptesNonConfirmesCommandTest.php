<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Command\PurgerComptesNonConfirmesCommand;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\force;

#[CoversClass(PurgerComptesNonConfirmesCommand::class)]
final class PurgerComptesNonConfirmesCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function testeur(): CommandTester
    {
        $application = new Application(self::bootKernel());

        return new CommandTester($application->find('app:comptes:purger-non-confirmes'));
    }

    private function existe(string $email): bool
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return null !== self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    private function ancien(string $email, int $jours = 10): UserFactory
    {
        return UserFactory::new()->unverified()->with(['email' => $email, 'createdAt' => force(new \DateTimeImmutable(\sprintf('-%d days', $jours)))]);
    }

    #[Test]
    public function ilSupprimeLesComptesNonConfirmesDeLaSemainePassee(): void
    {
        $this->ancien('vieux@exemple.test')->create();
        $this->ancien('recent@exemple.test', 3)->create();
        UserFactory::createOne(['email' => 'confirme@exemple.test', 'createdAt' => force(new \DateTimeImmutable('-30 days'))]);

        $testeur = $this->testeur();
        self::assertSame(Command::SUCCESS, $testeur->execute([]), $testeur->getDisplay());

        self::assertStringContainsString('1 compte(s) supprimé(s)', $testeur->getDisplay());
        self::assertFalse($this->existe('vieux@exemple.test'));
        self::assertTrue($this->existe('recent@exemple.test'), 'Moins de 7 jours : conservé.');
        self::assertTrue($this->existe('confirme@exemple.test'), 'Email confirmé : conservé.');
    }

    #[Test]
    public function ilNeSupprimeJamaisUnCompteAyantDesCommandesNiUnAdministrateur(): void
    {
        $cliente = $this->ancien('avec-commande@exemple.test')->create();
        OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $this->ancien('admin-non-confirme@exemple.test')->create(['roles' => ['ROLE_ADMIN']]);

        $testeur = $this->testeur();
        self::assertSame(Command::SUCCESS, $testeur->execute([]), $testeur->getDisplay());

        self::assertStringContainsString('0 compte(s) supprimé(s)', $testeur->getDisplay());
        self::assertTrue($this->existe('avec-commande@exemple.test'));
        self::assertTrue($this->existe('admin-non-confirme@exemple.test'));
    }

    #[Test]
    public function dryRunCompteSansRienSupprimer(): void
    {
        $this->ancien('vieux@exemple.test')->create();

        $testeur = $this->testeur();
        self::assertSame(Command::SUCCESS, $testeur->execute(['--dry-run' => true]), $testeur->getDisplay());

        self::assertStringContainsString('1 compte(s) seraient supprimé(s)', $testeur->getDisplay());
        self::assertTrue($this->existe('vieux@exemple.test'));
    }

    #[Test]
    public function lOptionJoursChangeLeDelai(): void
    {
        $this->ancien('trois-jours@exemple.test', 3)->create();

        $testeur = $this->testeur();
        $testeur->execute(['--jours' => '2']);

        self::assertFalse($this->existe('trois-jours@exemple.test'));
    }

    #[Test]
    public function unDelaiInvalideEstRefuse(): void
    {
        $this->ancien('vieux@exemple.test')->create();

        foreach (['0', '-3', 'abc', '1.5'] as $valeur) {
            $testeur = $this->testeur();
            self::assertSame(Command::INVALID, $testeur->execute(['--jours' => $valeur]), $valeur);
        }
        self::assertTrue($this->existe('vieux@exemple.test'));
    }
}
