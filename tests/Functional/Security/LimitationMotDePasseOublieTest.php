<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Controller\Security\ResetPasswordController;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(ResetPasswordController::class)]
final class LimitationMotDePasseOublieTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    private function demander(KernelBrowser $client, string $email): void
    {
        $client->request('GET', '/mot-de-passe-oublie');
        $client->submitForm('Envoyer le lien', ['password_reset_request_form[email]' => $email]);
    }

    /** Consomme les 5 demandes autorisées avec des adresses inconnues (aucun email envoyé). */
    private function epuiserLeQuota(KernelBrowser $client): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->demander($client, self::emailUnique());
            self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye', 302, \sprintf('La demande n°%d doit passer.', $i));
        }
    }

    #[Test]
    public function laSixiemeDemandeRecoitUn429(): void
    {
        $client = static::createClient();
        $this->epuiserLeQuota($client);

        $this->demander($client, self::emailUnique());

        self::assertResponseStatusCodeSame(429, 'La 6e demande depuis la même IP doit être refusée.');
        self::assertSelectorTextContains('.flash--error', 'Trop de demandes');
    }

    #[Test]
    public function laLimiteEstIdentiquePourUnEmailExistantEtAucunEmailNEstEnvoye(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);
        $this->epuiserLeQuota($client);

        $this->demander($client, $email);

        self::assertResponseStatusCodeSame(429, 'Un email existant doit recevoir le même 429 (anti-énumération).');
        self::assertSelectorTextContains('.flash--error', 'Trop de demandes');
        self::assertEmailCount(0, null, 'Aucun email ne doit partir pour la 6e demande.');
    }

    #[Test]
    public function laLimiteEstIdentiquePourUnEmailInconnu(): void
    {
        $client = static::createClient();
        $this->epuiserLeQuota($client);

        $this->demander($client, self::emailUnique());

        self::assertResponseStatusCodeSame(429, 'Un email inconnu doit recevoir le même 429 qu\'un email existant.');
        self::assertSelectorTextContains('.flash--error', 'Trop de demandes');
        self::assertEmailCount(0);
    }

    #[Test]
    public function lesCinqPremieresDemandesDeComptesExistantsEnvoientUnEmailChacune(): void
    {
        $client = static::createClient();

        for ($i = 1; $i <= 5; ++$i) {
            $email = self::emailUnique();
            UserFactory::createOne(['email' => $email]);
            $this->demander($client, $email);
            self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye');
            self::assertEmailCount(1, null, \sprintf('La demande n°%d doit envoyer un email.', $i));
        }

        $dernier = self::emailUnique();
        UserFactory::createOne(['email' => $dernier]);
        $this->demander($client, $dernier);

        self::assertResponseStatusCodeSame(429);
        self::assertEmailCount(0, null, 'La 6e demande ne doit envoyer aucun email.');
    }
}
