<?php

declare(strict_types=1);

namespace App\Tests\Functional\Demo;

use App\EventSubscriber\LimitesDeDemoSubscriber;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\Security\AideAuthentification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Limiteurs par compte de la démo (ADR 0009 § 8) : 10 validations de commande et 20 actions de paiement par heure.
 * Les jetons CSRF sont volontairement faux : la limite est consommée avant tout traitement.
 */
#[CoversClass(LimitesDeDemoSubscriber::class)]
final class LimitesDeDemoTest extends WebTestCase
{
    use AideAuthentification;
    use Factories;
    use ResetDatabase;

    private function valider(KernelBrowser $client): int
    {
        $client->request('POST', '/commande/valider', ['_token' => 'faux', 'empreinte' => 'faux']);

        return $client->getResponse()->getStatusCode();
    }

    private function echecDePaiement(KernelBrowser $client, string $idCommande): int
    {
        $client->request('POST', '/paiement/'.$idCommande.'/echec', ['_token' => 'faux']);

        return $client->getResponse()->getStatusCode();
    }

    #[Test]
    public function laOnziemeValidationDeCommandeEstRefuseeEn429(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['email' => self::emailUnique()]));

        for ($i = 1; $i <= 10; ++$i) {
            self::assertNotSame(429, $this->valider($client), \sprintf('La validation n°%d doit être traitée.', $i));
        }

        self::assertSame(429, $this->valider($client));
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
        self::assertGreaterThan(0, (int) $client->getResponse()->headers->get('Retry-After'));
    }

    #[Test]
    public function laLimiteDeValidationEstParCompte(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['email' => self::emailUnique()]));
        for ($i = 1; $i <= 11; ++$i) {
            $this->valider($client);
        }
        self::assertSame(429, $this->valider($client));

        $client->loginUser(UserFactory::createOne(['email' => self::emailUnique()]));
        self::assertNotSame(429, $this->valider($client), 'Une autre cliente (même IP) n\'est pas limitée.');
    }

    #[Test]
    public function leVingtEtUniemePaiementSimuleEstRefuseEn429(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne(['email' => self::emailUnique()]);
        $client->loginUser($cliente);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $id = $commande->getId()->toRfc4122();

        for ($i = 1; $i <= 20; ++$i) {
            self::assertSame(303, $this->echecDePaiement($client, $id), \sprintf('L\'action n°%d doit être traitée.', $i));
        }

        self::assertSame(429, $this->echecDePaiement($client, $id));
        // Les trois actions partagent le même compteur ; la page (GET) n'est jamais limitée.
        $client->request('POST', '/paiement/'.$id.'/abandon', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(429);
        $client->request('GET', '/paiement/'.$id);
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function lesLimitesDeCommandeEtDePaiementSontIndependantes(): void
    {
        $client = static::createClient();
        $cliente = UserFactory::createOne(['email' => self::emailUnique()]);
        $client->loginUser($cliente);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);

        for ($i = 1; $i <= 11; ++$i) {
            $this->valider($client);
        }
        self::assertSame(429, $this->valider($client));

        self::assertSame(303, $this->echecDePaiement($client, $commande->getId()->toRfc4122()));
    }
}
