<?php

declare(strict_types=1);

namespace App\Tests\Functional\Legal;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Stripe n'est cité (sous-traitant, bandeau de démo) que lorsque `PAYMENT_GATEWAY=stripe` (ADR 0013, lot 4).
 */
final class MentionDeStripeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private string $ancienneValeur = 'fake';

    protected function setUp(): void
    {
        parent::setUp();
        $this->ancienneValeur = $_SERVER['PAYMENT_GATEWAY'] ?? 'fake';
        $this->viderLeCache();
    }

    protected function tearDown(): void
    {
        $_SERVER['PAYMENT_GATEWAY'] = $_ENV['PAYMENT_GATEWAY'] = $this->ancienneValeur;
        $this->viderLeCache();
        parent::tearDown();
    }

    private function viderLeCache(): void
    {
        $cache = static::getContainer()->get('cache.app');
        $cache->delete('legal.commande_stripe_existe');
        self::ensureKernelShutdown();
    }

    private function creerCommandeStripe(): void
    {
        static::createClient();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 3]), 1]])->enAttenteDePaiement()->create();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement(
            'UPDATE customer_order SET payment_gateway = :g, payment_reference = :r WHERE id = :id',
            ['g' => 'stripe', 'r' => 'pi_test_legal', 'id' => $commande->getId()->toBinary()],
        );
        $this->viderLeCache();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function langues(): iterable
    {
        yield 'français' => [''];
        yield 'anglais' => ['/en'];
        yield 'japonais' => ['/ja'];
    }

    private function contenu(string $passerelle, string $url): string
    {
        $_SERVER['PAYMENT_GATEWAY'] = $_ENV['PAYMENT_GATEWAY'] = $passerelle;
        $client = static::createClient();
        $client->request('GET', $url, server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertResponseIsSuccessful();

        return (string) $client->getResponse()->getContent();
    }

    #[Test]
    #[DataProvider('langues')]
    public function stripeEstCiteSousTraitantSeulementQuandIlEstActif(string $prefixe): void
    {
        $avec = $this->contenu('stripe', $prefixe.'/donnees-personnelles');
        self::assertStringContainsString('Stripe Payments Europe Limited', $avec);
        self::assertStringContainsString('stripe.com', $avec);

        self::ensureKernelShutdown();
        $sans = $this->contenu('fake', $prefixe.'/donnees-personnelles');
        self::assertStringNotContainsString('Stripe', $sans);
    }

    #[Test]
    #[DataProvider('langues')]
    public function stripeInactifAvecUneCommandeStripeResteMentionne(string $prefixe): void
    {
        $this->creerCommandeStripe();

        $donnees = $this->contenu('fake', $prefixe.'/donnees-personnelles');
        self::assertStringContainsString('Stripe Payments Europe Limited', $donnees);
        self::assertStringContainsString('stripe.com', $donnees);

        self::ensureKernelShutdown();
        self::assertStringContainsString('Stripe', $this->contenu('fake', $prefixe.'/mentions-legales'));

        // Le bandeau, lui, suit la passerelle active.
        self::ensureKernelShutdown();
        self::assertStringNotContainsString('4242', $this->contenu('fake', $prefixe.'/connexion'));
    }

    #[Test]
    #[DataProvider('langues')]
    public function leTexteDesIdentifiantsDecritLeCode(string $prefixe): void
    {
        $contenu = $this->contenu('stripe', $prefixe.'/donnees-personnelles');

        self::assertStringNotContainsString('cs_…', $contenu);
        self::assertStringContainsString('pi_…', $contenu);
        self::assertStringContainsString('evt_…', $contenu);
        self::assertStringContainsString('re_…', $contenu);
        self::assertStringContainsString('payment_reference', $contenu);
    }

    #[Test]
    public function lesIdentifiantsSontDecritsCommePseudonymes(): void
    {
        self::assertStringContainsString('identifiants pseudonymes', $this->contenu('stripe', '/donnees-personnelles'));
        self::ensureKernelShutdown();
        self::assertStringNotContainsString('ne permettent pas, à eux seuls', $this->contenu('stripe', '/donnees-personnelles'));
        self::ensureKernelShutdown();
        self::assertStringContainsString('pseudonymous identifiers', $this->contenu('stripe', '/en/donnees-personnelles'));
        self::ensureKernelShutdown();
        self::assertStringContainsString('仮名の識別子', $this->contenu('stripe', '/ja/donnees-personnelles'));
    }

    #[Test]
    #[DataProvider('langues')]
    public function lesMentionsLegalesSuiventLaPasserelle(string $prefixe): void
    {
        self::assertStringContainsString('Stripe', $this->contenu('stripe', $prefixe.'/mentions-legales'));
        self::ensureKernelShutdown();
        self::assertStringNotContainsString('Stripe', $this->contenu('fake', $prefixe.'/mentions-legales'));
    }

    #[Test]
    #[DataProvider('langues')]
    public function leBandeauAnnonceLeModeTestStripeSeulementQuandIlEstActif(string $prefixe): void
    {
        $avec = $this->contenu('stripe', $prefixe.'/connexion');
        self::assertStringContainsString('4242 4242 4242 4242', $avec);

        self::ensureKernelShutdown();
        $sans = $this->contenu('fake', $prefixe.'/connexion');
        self::assertStringNotContainsString('4242', $sans);
        self::assertStringContainsString('demo-banner', $sans);
    }
}
