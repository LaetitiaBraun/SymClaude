<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Controller\Security\SecurityController;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(SecurityController::class)]
final class ConnexionTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    #[Test]
    public function desIdentifiantsValidesRedirigentVersLeCompteEtAuthentifient(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        self::soumettreConnexion($client, $email, UserFactory::DEV_PASSWORD);

        self::assertResponseRedirects('/compte', null, 'La connexion réussie doit rediriger vers /compte.');
        self::assertTrue(self::estAuthentifie($client), 'L\'utilisateur doit être authentifié.');
    }

    #[Test]
    public function unMauvaisMotDePasseAfficheUneErreurEnFrancaisSansAuthentifier(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        self::soumettreConnexion($client, $email, 'mauvais-mot-de-passe');
        self::assertResponseRedirects('/connexion');
        $client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'Identifiants invalides', 'Le message d\'erreur doit être en français.');
        self::assertFalse(self::estAuthentifie($client), 'Aucune authentification ne doit avoir eu lieu.');
    }

    #[Test]
    public function unJetonCsrfAltereEstRefuse(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        self::soumettreConnexion($client, $email, UserFactory::DEV_PASSWORD, false, 'jeton-falsifie');
        self::assertResponseRedirects('/connexion');
        $client->followRedirect();

        self::assertSelectorExists('.flash--error', 'Un message d\'erreur doit signaler le jeton invalide.');
        self::assertFalse(self::estAuthentifie($client), 'Un jeton CSRF invalide ne doit pas authentifier.');
    }

    #[Test]
    public function unEmailAvecMajusculesEtEspacesPermetLaConnexion(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        self::soumettreConnexion($client, '  '.mb_strtoupper($email).'  ', UserFactory::DEV_PASSWORD);

        self::assertResponseRedirects('/compte', null, 'Les majuscules et espaces autour de l\'email doivent être tolérés.');
        self::assertTrue(self::estAuthentifie($client));
    }

    #[Test]
    public function laSixiemeTentativeEstBloqueeMemeAvecLeBonMotDePasse(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        for ($i = 1; $i <= 5; ++$i) {
            self::soumettreConnexion($client, $email, 'mauvais-mot-de-passe');
        }
        self::soumettreConnexion($client, $email, UserFactory::DEV_PASSWORD);
        self::assertResponseRedirects('/connexion', null, 'La 6e tentative doit être bloquée.');
        $client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'Trop de tentatives', 'Un message de blocage doit s\'afficher.');
        self::assertFalse(self::estAuthentifie($client), 'Le bon mot de passe ne doit pas passer pendant le blocage.');
    }

    #[Test]
    public function seSouvenirDeMoiCocheePoseLeCookieRememberme(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        self::soumettreConnexion($client, $email, UserFactory::DEV_PASSWORD, true);

        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'), 'Le cookie REMEMBERME doit être présent.');
    }

    #[Test]
    public function seSouvenirDeMoiNonCocheeNePoseAucunCookieRememberme(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        UserFactory::createOne(['email' => $email]);

        self::soumettreConnexion($client, $email, UserFactory::DEV_PASSWORD, false);

        self::assertNull($client->getCookieJar()->get('REMEMBERME'), 'Le cookie REMEMBERME ne doit pas exister.');
    }

    #[Test]
    public function laDeconnexionParGetEstRefusee(): void
    {
        $client = static::createClient();
        $client->request('GET', '/deconnexion');

        self::assertResponseStatusCodeSame(405);
    }

    #[Test]
    public function laDeconnexionParPostAvecJetonDeconnecteLUtilisateur(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne(['email' => self::emailUnique()]);
        $client->loginUser($utilisateur);

        $client->request('GET', '/compte');
        $client->submit($client->getCrawler()->selectButton('Déconnexion')->form());

        self::assertResponseRedirects(null, null, 'La déconnexion doit rediriger.');
        self::assertFalse(self::estAuthentifie($client), 'L\'utilisateur doit être déconnecté.');
    }

    #[Test]
    public function laDeconnexionParPostSansJetonEstRefusee(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne(['email' => self::emailUnique()]);
        $client->loginUser($utilisateur);

        $client->request('POST', '/deconnexion');

        self::assertGreaterThanOrEqual(400, $client->getResponse()->getStatusCode(), 'Sans jeton CSRF la déconnexion doit être refusée.');
        self::assertTrue(self::estAuthentifie($client), 'L\'utilisateur doit rester connecté.');
    }
}
