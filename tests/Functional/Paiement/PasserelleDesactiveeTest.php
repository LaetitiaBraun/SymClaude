<?php

declare(strict_types=1);

namespace App\Tests\Functional\Paiement;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Routing\PasserelleSimulee;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Les routes du paiement simulé ne répondent que si PAYMENT_GATEWAY vaut `fake`.
 */
#[CoversClass(PasserelleSimulee::class)]
final class PasserelleDesactiveeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private ?string $ancienneValeur = null;

    #[After]
    protected function restaurerLaVariable(): void
    {
        if (null === $this->ancienneValeur) {
            unset($_SERVER['PAYMENT_GATEWAY'], $_ENV['PAYMENT_GATEWAY']);

            return;
        }
        $_SERVER['PAYMENT_GATEWAY'] = $_ENV['PAYMENT_GATEWAY'] = $this->ancienneValeur;
        $this->ancienneValeur = null;
    }

    private function definirLaPasserelle(string $valeur): void
    {
        $this->ancienneValeur = $_SERVER['PAYMENT_GATEWAY'] ?? 'fake';
        $_SERVER['PAYMENT_GATEWAY'] = $_ENV['PAYMENT_GATEWAY'] = $valeur;
    }

    #[Test]
    public function toutesLesRoutesRepondent404QuandLaPasserelleNEstPasLaSimulation(): void
    {
        $this->definirLaPasserelle('stripe');
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $client->loginUser($cliente);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 2]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $id = $commande->getId()->toRfc4122();

        $client->request('GET', '/paiement/'.$id);
        self::assertResponseStatusCodeSame(404, 'La page de paiement ne doit pas exister.');

        foreach (['succes', 'echec', 'abandon'] as $action) {
            $client->request('POST', \sprintf('/paiement/%s/%s', $id, $action), ['_token' => 'x']);
            self::assertResponseStatusCodeSame(404, \sprintf('POST %s ne doit pas exister.', $action));
        }
    }

    #[Test]
    public function laPageDePaiementRepondQuandLaPasserelleEstLaSimulation(): void
    {
        $this->definirLaPasserelle('fake');
        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $client->loginUser($cliente);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 2]), 1]])->enAttenteDePaiement()->create(['user' => $cliente]);

        $client->request('GET', '/paiement/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }
}
