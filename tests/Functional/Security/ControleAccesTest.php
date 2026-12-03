<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Controller\AccountController;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(AccountController::class)]
final class ControleAccesTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    #[Test]
    public function unAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/compte');

        self::assertResponseRedirects('/connexion', 302, 'Un anonyme doit être renvoyé vers la connexion.');
    }

    #[Test]
    public function unUtilisateurConnecteVoitSonEmailEtSonStatut(): void
    {
        $client = static::createClient();
        $email = self::emailUnique();
        $client->loginUser(UserFactory::createOne(['email' => $email]));

        $client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl.details', $email);
        self::assertSelectorTextContains('dl.details', 'Adresse confirmée');
    }

    #[Test]
    public function unUtilisateurNonVerifieVoitUnStatutNonConfirme(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->unverified()->create(['email' => self::emailUnique()]));

        $client->request('GET', '/compte');

        self::assertSelectorTextContains('dl.details', 'Adresse non confirmée');
    }

    #[Test]
    public function unAdministrateurHeriteDeRoleUserEtAccedeAuCompte(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create(['email' => self::emailUnique()]));

        $client->request('GET', '/compte');

        self::assertResponseIsSuccessful('ROLE_ADMIN doit hériter de ROLE_USER.');
    }
}
