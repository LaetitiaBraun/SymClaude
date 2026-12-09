<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Dto\RegistrationData;
use App\Exception\EmailDejaUtiliseException;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Service\EnvoyeurEmail;
use App\Service\PasswordResetService;
use App\Service\RegistrationService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordToken;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * B4 (inscription concurrente) et réinitialisation atomique du mot de passe.
 *
 * Côté contrôleur, la course n'est pas testée de bout en bout : RegistrationService est `final`
 * (non doublable). `inscrire()` traite l'exception comme une adresse déjà prise (réponse neutre,
 * email au titulaire) ; le DTO n'a plus de contrainte UniqueEntity (énumération des comptes).
 */
final class InscriptionConcurrenteEtReinitialisationAtomiqueTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'Piano-Clavier-2026!x';

    #[Test]
    public function uneCourseSurLEmailLeveEmailDejaUtiliseEtPasLaViolationBrute(): void
    {
        self::bootKernel();
        $email = 'course-'.bin2hex(random_bytes(4)).'@example.com';
        // Le « concurrent » a créé le compte entre la recherche de l'adresse et le flush.
        UserFactory::createOne(['email' => $email]);

        $donnees = new RegistrationData();
        $donnees->email = $email;
        $donnees->plainPassword = self::MOT_DE_PASSE;

        try {
            static::getContainer()->get(RegistrationService::class)->register($donnees);
            self::fail('Une EmailDejaUtiliseException était attendue.');
        } catch (EmailDejaUtiliseException $exception) {
            self::assertInstanceOf(UniqueConstraintViolationException::class, $exception->getPrevious(), 'La violation d\'origine doit être conservée.');
        }
    }

    #[Test]
    public function siLEnregistrementDuMotDePasseEchoueLeJetonResteUtilisable(): void
    {
        self::bootKernel();
        $c = static::getContainer();
        $utilisateur = UserFactory::createOne(['email' => 'jeton-'.bin2hex(random_bytes(4)).'@example.com']);
        $helper = $c->get(ResetPasswordHelperInterface::class);
        $jeton = $helper->generateResetToken($utilisateur)->getToken();
        $ancienHash = $this->hashEnBase($utilisateur->getId()->toRfc4122());

        $emEnPanne = new class($c->get(EntityManagerInterface::class)) extends EntityManagerDecorator {
            public function flush(): void
            {
                throw new \RuntimeException('Panne simulée au flush.');
            }
        };

        try {
            $this->service($emEnPanne, $helper)->reset($jeton, 'Nouvelle-Phrase-2026!z');
            self::fail('La panne simulée devait remonter.');
        } catch (\RuntimeException) {
        }

        self::assertSame($ancienHash, $this->hashEnBase($utilisateur->getId()->toRfc4122()), 'Le mot de passe ne doit pas avoir changé.');
        // Le jeton reste valide : une validation ne lève pas d'exception.
        $helper->validateTokenAndFetchUser($jeton);
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function siLaSuppressionDuJetonEchoueLeMotDePasseEstRestaure(): void
    {
        self::bootKernel();
        $c = static::getContainer();
        $utilisateur = UserFactory::createOne(['email' => 'jeton-'.bin2hex(random_bytes(4)).'@example.com']);
        $reel = $c->get(ResetPasswordHelperInterface::class);
        $jeton = $reel->generateResetToken($utilisateur)->getToken();
        $ancienHash = $this->hashEnBase($utilisateur->getId()->toRfc4122());

        $helperEnPanne = new class($reel) implements ResetPasswordHelperInterface {
            public function __construct(private readonly ResetPasswordHelperInterface $reel)
            {
            }

            public function generateResetToken(object $user): ResetPasswordToken
            {
                return $this->reel->generateResetToken($user);
            }

            public function validateTokenAndFetchUser(string $fullToken): object
            {
                return $this->reel->validateTokenAndFetchUser($fullToken);
            }

            public function removeResetRequest(string $fullToken): void
            {
                throw new \RuntimeException('Panne simulée à la suppression du jeton.');
            }

            public function getTokenLifetime(): int
            {
                return $this->reel->getTokenLifetime();
            }

            public function generateFakeResetToken(?int $resetRequestLifetime = null): ResetPasswordToken
            {
                return $this->reel->generateFakeResetToken($resetRequestLifetime);
            }
        };

        try {
            $this->service($c->get(EntityManagerInterface::class), $helperEnPanne)->reset($jeton, 'Nouvelle-Phrase-2026!z');
            self::fail('La panne simulée devait remonter.');
        } catch (\RuntimeException) {
        }

        self::assertSame($ancienHash, $this->hashEnBase($utilisateur->getId()->toRfc4122()), 'Le changement de mot de passe doit être annulé avec la transaction.');
    }

    private function service(EntityManagerInterface $em, ResetPasswordHelperInterface $helper): PasswordResetService
    {
        $c = static::getContainer();

        return new PasswordResetService(
            $helper,
            $c->get(UserRepository::class),
            $c->get(EnvoyeurEmail::class),
            $c->get(UserPasswordHasherInterface::class),
            $em,
            $c->get(LoggerInterface::class),
            $c->get(TranslatorInterface::class),
        );
    }

    private function hashEnBase(string $uuid): string
    {
        return (string) static::getContainer()->get(Connection::class)->fetchOne(
            'SELECT password FROM app_user WHERE id = :id',
            ['id' => $uuid],
        );
    }
}
