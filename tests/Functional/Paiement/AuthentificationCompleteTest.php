<?php

declare(strict_types=1);

namespace App\Tests\Functional\Paiement;

use App\Entity\Order;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\Commande\AidePanier;
use App\Tests\Functional\Security\AideAuthentification;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Valider une commande, payer ou abandonner exigent une authentification complète :
 * le cookie « se souvenir de moi » seul renvoie vers la connexion, sans changement d'état.
 */
final class AuthentificationCompleteTest extends WebTestCase
{
    use AideAuthentification;
    use AidePanier;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    /**
     * Se connecte avec « se souvenir de moi », puis supprime la session : seul le cookie REMEMBERME reste.
     */
    private function seulementRememberMe(KernelBrowser $client, User $cliente): void
    {
        self::soumettreConnexion($client, (string) $cliente->getEmail(), UserFactory::DEV_PASSWORD, true);
        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'));
        foreach ($client->getCookieJar()->all() as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                $client->getCookieJar()->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }
    }

    private function statut(Order $commande): string
    {
        return (string) static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    #[Test]
    public function unCookieRememberMeSeulRenvoieVersLaConnexionPuisRameneSurLaPageDePaiement(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 3]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $id = $commande->getId()->toRfc4122();
        $this->seulementRememberMe($client, $cliente);

        $client->request('GET', '/paiement/'.$id);
        self::assertResponseRedirects('/connexion', 302, 'Remember-me seul : reconnexion exigée.');

        self::soumettreConnexion($client, (string) $cliente->getEmail(), UserFactory::DEV_PASSWORD);
        self::assertResponseRedirects('/paiement/'.$id, 302, 'Après connexion : retour sur la page de paiement.');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function unCookieRememberMeSeulNePermetNiPaiementNiAbandonNiValidation(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 3]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $id = $commande->getId()->toRfc4122();
        $this->seulementRememberMe($client, $cliente);

        foreach (['succes', 'echec', 'abandon'] as $action) {
            $client->request('POST', \sprintf('/paiement/%s/%s', $id, $action), ['_token' => 'x']);
            self::assertResponseRedirects('/connexion', 302, \sprintf('POST %s : reconnexion exigée.', $action));
        }
        self::assertSame('pending_payment', $this->statut($commande), 'Aucun changement d\'état.');

        $avant = $this->nombreDeCommandes();
        $client->request('GET', '/commande');
        self::assertResponseRedirects('/connexion', 302, 'GET /commande : reconnexion exigée.');
        $client->request('POST', '/commande/valider', ['_token' => 'x', 'empreinte' => str_repeat('a', 64)]);
        self::assertResponseRedirects('/connexion', 302, 'POST /commande/valider : reconnexion exigée.');
        self::assertSame($avant, $this->nombreDeCommandes(), 'Aucune commande créée.');
    }

    #[Test]
    public function uneAutreClienteParRememberMeEstRedirigeeSansRecevoirDe404(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 3]), 1]])->enAttenteDePaiement()->create(['user' => $proprietaire]);
        $this->seulementRememberMe($client, $autre);

        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());

        self::assertResponseRedirects('/connexion', 302, 'La connexion est exigée avant tout contrôle de propriété (pas de 404 révélateur).');
    }
}
