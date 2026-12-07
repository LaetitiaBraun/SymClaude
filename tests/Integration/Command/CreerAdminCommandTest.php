<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Service\Admin\CreationAdministrateur;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CreerAdminCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'Cl@vier-Noir-2026-Fort!';

    #[Test]
    public function la_commande_cree_un_administrateur_verifie_au_mot_de_passe_hache(): void
    {
        $testeur = $this->testeur();
        $testeur->setInputs([self::MOT_DE_PASSE, self::MOT_DE_PASSE]);

        self::assertSame(0, $testeur->execute(['email' => '  Admin.Prod@Exemple.TEST ']), $testeur->getDisplay());

        $user = $this->utilisateur('admin.prod@exemple.test');
        self::assertTrue($user->isAdministrateur(), 'ROLE_ADMIN attendu.');
        self::assertTrue($user->isVerified(), 'Email marqué vérifié.');
        self::assertNotSame(self::MOT_DE_PASSE, $user->getPassword());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::MOT_DE_PASSE));
        self::assertStringNotContainsString(self::MOT_DE_PASSE, $testeur->getDisplay(), 'Le mot de passe saisi n\'est jamais réaffiché.');
    }

    #[Test]
    public function l_option_aleatoire_genere_un_mot_de_passe_fort_affiche_une_fois(): void
    {
        $testeur = $this->testeur();

        self::assertSame(0, $testeur->execute(['email' => 'alea@exemple.test', '--aleatoire' => true]), $testeur->getDisplay());

        self::assertSame(1, preg_match('/affiché une seule fois : (\S+)/', $testeur->getDisplay(), $trouve), $testeur->getDisplay());
        $motDePasse = $trouve[1];
        self::assertGreaterThanOrEqual(24, \strlen($motDePasse));
        $user = $this->utilisateur('alea@exemple.test');
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, $motDePasse));
        self::assertSame(1, substr_count($testeur->getDisplay(), $motDePasse), 'Affiché une seule fois.');
    }

    #[Test]
    public function un_email_deja_utilise_est_refuse(): void
    {
        $testeur = $this->testeur();
        UserFactory::createOne(['email' => 'existant@exemple.test']);
        $testeur->setInputs([self::MOT_DE_PASSE, self::MOT_DE_PASSE]);

        self::assertSame(1, $testeur->execute(['email' => 'existant@exemple.test']));
        self::assertStringContainsString('existe déjà', $testeur->getDisplay());
        self::assertFalse($this->utilisateur('existant@exemple.test')->isAdministrateur(), 'Le compte existant n\'est pas promu.');
    }

    #[Test]
    public function un_mot_de_passe_faible_est_refuse(): void
    {
        $testeur = $this->testeur();
        $testeur->setInputs(['password', 'password']);

        self::assertSame(1, $testeur->execute(['email' => 'faible@exemple.test']));
        self::assertNull(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'faible@exemple.test']));
    }

    #[Test]
    public function une_confirmation_differente_est_refusee(): void
    {
        $testeur = $this->testeur();
        $testeur->setInputs([self::MOT_DE_PASSE, self::MOT_DE_PASSE.'x']);

        self::assertSame(1, $testeur->execute(['email' => 'confirm@exemple.test']));
        self::assertNull(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'confirm@exemple.test']));
    }

    #[Test]
    public function une_adresse_invalide_est_refusee(): void
    {
        $testeur = $this->testeur();

        self::assertSame(1, $testeur->execute(['email' => 'pas-un-email', '--aleatoire' => true]));
    }

    #[Test]
    public function le_journal_contient_l_uuid_et_jamais_l_email_ni_le_mot_de_passe(): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();
        $journal = new class extends AbstractLogger {
            /** @var list<string> */
            public array $lignes = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lignes[] = $message.' '.json_encode($context);
            }
        };
        $service = new CreationAdministrateur(
            $conteneur->get(UserPasswordHasherInterface::class),
            $conteneur->get(EntityManagerInterface::class),
            $conteneur->get('App\Repository\UserRepository'),
            $conteneur->get('validator'),
            $journal,
        );

        $user = $service->creer('journal@exemple.test', self::MOT_DE_PASSE);

        $texte = implode("\n", $journal->lignes);
        self::assertStringContainsString($user->getId()->toRfc4122(), $texte);
        self::assertStringNotContainsString('journal@exemple.test', $texte);
        self::assertStringNotContainsString(self::MOT_DE_PASSE, $texte);
    }

    private function testeur(): CommandTester
    {
        self::bootKernel();

        return new CommandTester((new Application(self::$kernel))->find('app:admin:creer'));
    }

    private function utilisateur(string $email): User
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertNotNull($user, 'Le compte doit exister.');

        return $user;
    }
}
