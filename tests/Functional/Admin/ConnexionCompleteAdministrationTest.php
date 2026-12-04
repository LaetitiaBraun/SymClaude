<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\Security\AideAuthentification;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Le back-office exige une connexion complète : le cookie « se souvenir de moi » seul,
 * même pour un administrateur, renvoie vers la connexion sans aucun effet.
 */
final class ConnexionCompleteAdministrationTest extends WebTestCase
{
    use AideAdministration;
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    #[Test]
    public function unAdministrateurConnecteParCookieSeulEstRedirigeVersLaConnexionSansEffet(): void
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create(['email' => 'admin-rm@example.com']);
        $piano = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$piano, 1]])->payee()->create();

        // Connexion avec « se souvenir de moi », puis suppression de la session : seul REMEMBERME reste.
        self::soumettreConnexion($client, 'admin-rm@example.com', UserFactory::DEV_PASSWORD, true);
        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'));
        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful('Connexion complète : le back-office est accessible.');
        foreach ($client->getCookieJar()->all() as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                $client->getCookieJar()->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }

        $client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion', 302, 'GET /admin : reconnexion exigée.');
        $client->request('GET', '/admin/pianos');
        self::assertResponseRedirects('/connexion', 302);

        $client->request('POST', self::url('commandes', $commande->getId(), '/rembourser'), ['_token' => 'x']);
        self::assertResponseRedirects('/connexion', 302, 'POST d\'action : reconnexion exigée.');
        $client->request('POST', self::url('comptes', $admin->getId(), '/retirer-admin'), ['_token' => 'x']);
        self::assertResponseRedirects('/connexion', 302);

        self::assertSame('paid', $this->statutDe($commande), 'Aucun changement d\'état.');
        self::assertSame(5, $this->stockDe($piano));
        self::assertContains('ROLE_ADMIN', $this->rolesDe($admin));
    }
}
