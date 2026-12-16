<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Controller\Security\ResetPasswordController;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(ResetPasswordController::class)]
final class MotDePasseOublieTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    private const NOUVEAU_MOT_DE_PASSE = 'Nouvelle-Phrase-2026!z';
    private const PREFIXE_LIEN = 'http://localhost/mot-de-passe-oublie/reinitialiser/';

    private function demander(KernelBrowser $client, string $email): void
    {
        $client->request('GET', '/mot-de-passe-oublie');
        $client->submitForm('Envoyer le lien', ['password_reset_request_form[email]' => $email]);
    }

    private function message(): Email
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

        return $message;
    }

    private function lienRecu(): string
    {
        return self::extraireLien($this->message(), self::PREFIXE_LIEN);
    }

    private function reinitialiser(KernelBrowser $client, string $lien, string $mdp): void
    {
        $client->request('GET', $lien);
        $client->followRedirect();
        $client->submitForm('Enregistrer le mot de passe', [
            'new_password_form[plainPassword][first]' => $mdp,
            'new_password_form[plainPassword][second]' => $mdp,
        ]);
    }

    #[Test]
    public function unEmailExistantRedirigeVersLaConfirmationEtEnvoieUnEmail(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        $this->demander($client, $email);

        self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye');
        self::assertEmailCount(1);
        self::assertSame($email, $this->message()->getTo()[0]->getAddress());
    }

    #[Test]
    public function unEmailInconnuDonneLaMemeReponseSansEnvoyerDEmail(): void
    {
        $client = static::createClient();

        $this->demander($client, self::emailUnique());

        self::assertResponseRedirects('/mot-de-passe-oublie/email-envoye', 302, 'Même redirection que pour un email connu (anti-énumération).');
        self::assertEmailCount(0);
    }

    #[Test]
    public function leLienMeneAuFormulaireEtLeJetonDisparaitDeLUrl(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);
        $this->demander($client, $email);
        $lien = $this->lienRecu();
        $jeton = substr($lien, \strlen(self::PREFIXE_LIEN));

        $client->request('GET', $lien);

        self::assertResponseRedirects('/mot-de-passe-oublie/reinitialiser');
        self::assertStringNotContainsString($jeton, (string) $client->getResponse()->headers->get('Location'), 'Le jeton ne doit plus figurer dans l\'URL.');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[type="password"]');
    }

    #[Test]
    public function leNouveauMotDePassePermetLaConnexionEtPasLAncien(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);
        $this->demander($client, $email);

        $this->reinitialiser($client, $this->lienRecu(), self::NOUVEAU_MOT_DE_PASSE);
        self::assertResponseRedirects('/connexion');

        self::soumettreConnexion($client, $email, UserFactory::DEV_PASSWORD);
        self::assertFalse(self::estAuthentifie($client), 'L\'ancien mot de passe ne doit plus fonctionner.');

        self::soumettreConnexion($client, $email, self::NOUVEAU_MOT_DE_PASSE);
        self::assertResponseRedirects('/compte');
        self::assertTrue(self::estAuthentifie($client), 'Le nouveau mot de passe doit fonctionner.');
    }

    #[Test]
    public function leJetonEstAUsageUnique(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);
        $this->demander($client, $email);
        $lien = $this->lienRecu();
        $this->reinitialiser($client, $lien, self::NOUVEAU_MOT_DE_PASSE);
        self::assertResponseRedirects('/connexion', null, 'La première réinitialisation doit réussir.');

        $client->request('GET', $lien);
        $client->followRedirect();

        self::assertResponseRedirects('/mot-de-passe-oublie', null, 'Le jeton déjà utilisé doit être refusé.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'invalide ou a expiré');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function adressesRefuseesParLaNormeProvider(): iterable
    {
        yield 'deux points consécutifs' => ['a..b@example.com'];
        yield 'point initial' => ['.a@example.com'];
        yield 'point avant l\'arobase' => ['a.@example.com'];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('adressesRefuseesParLaNormeProvider')]
    public function uneAdresseContraireALaNormeEstRefuseeEn422SansEmail(string $adresse): void
    {
        $client = static::createClient();

        $this->demander($client, $adresse);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }
}
