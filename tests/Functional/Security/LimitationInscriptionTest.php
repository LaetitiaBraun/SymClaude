<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Controller\Security\RegistrationController;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(RegistrationController::class)]
final class LimitationInscriptionTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE_SOLIDE = 'Piano-Clavier-2026!x';

    private function inscrire(KernelBrowser $client, string $email, ?string $confirmation = null): void
    {
        $client->request('GET', '/inscription');
        $client->submitForm('Créer mon compte', [
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE_SOLIDE,
            'registration_form[plainPassword][second]' => $confirmation ?? self::MOT_DE_PASSE_SOLIDE,
        ]);
    }

    private function compteExiste(string $email): bool
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return null !== $em->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    #[Test]
    public function laSixiemeInscriptionDepuisLaMemeIpRecoitUn429SansCreerDeCompte(): void
    {
        $client = static::createClient();

        for ($i = 1; $i <= 5; ++$i) {
            $this->inscrire($client, self::emailUnique());
            self::assertResponseRedirects('/connexion', 302, \sprintf('L\'inscription n°%d doit passer.', $i));
        }

        $sixieme = self::emailUnique();
        $this->inscrire($client, $sixieme);

        self::assertResponseStatusCodeSame(429, 'La 6e inscription depuis la même IP doit être refusée.');
        self::assertSelectorTextContains('.flash--error', 'Trop de tentatives d’inscription.');
        self::assertFalse($this->compteExiste($sixieme), 'Aucun compte ne doit être créé pour la 6e inscription.');
        self::assertEmailCount(0, null, 'Aucun email de vérification pour une inscription refusée.');
    }

    #[Test]
    public function lesErreursDeValidationNeConsommentPasLeQuota(): void
    {
        $client = static::createClient();

        for ($i = 1; $i <= 10; ++$i) {
            $this->inscrire($client, self::emailUnique(), 'Confirmation-differente-1!');
            self::assertResponseStatusCodeSame(422, 'Un formulaire invalide est rejeté par la validation.');
        }

        for ($i = 1; $i <= 5; ++$i) {
            $this->inscrire($client, self::emailUnique());
            self::assertResponseRedirects('/connexion', 302, \sprintf('Après 10 formulaires invalides, l\'inscription valide n°%d doit encore passer.', $i));
        }

        $this->inscrire($client, self::emailUnique());
        self::assertResponseStatusCodeSame(429, 'Seules les 5 inscriptions valides comptent : la 6e est refusée.');
    }

    #[Test]
    public function lesTentativesInvalidesSontLimiteesAVingtParHeureEtParIp(): void
    {
        $client = static::createClient();

        for ($i = 1; $i <= 20; ++$i) {
            $this->inscrire($client, self::emailUnique(), 'Confirmation-differente-1!');
            self::assertResponseStatusCodeSame(422, \sprintf('La tentative invalide n°%d est encore validée normalement.', $i));
        }

        $this->inscrire($client, self::emailUnique(), 'Confirmation-differente-1!');
        self::assertResponseStatusCodeSame(429, 'La 21e soumission, même invalide, doit être refusée.');
        self::assertSelectorTextContains('.flash--error', 'Trop de tentatives d’inscription.');
    }
}
