<?php

declare(strict_types=1);

namespace App\Tests\Functional\Paiement;

use App\Entity\Order;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Webhook\LimiteurWebhookSubscriber;
use App\Webhook\StripeRequestParser;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * `POST /webhook/stripe` de bout en bout (ADR 0013 § 4) : signature, mode test, limiteur, absence de session, et chaîne
 * jusqu'à la commande payée (Messenger synchrone en test). L'API Stripe est doublée ; les charges utiles sont signées ici
 * avec le secret factice de `.env.test`.
 */
#[CoversClass(StripeRequestParser::class)]
#[CoversClass(LimiteurWebhookSubscriber::class)]
final class WebhookStripeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const SECRET = 'whsec_test_factice';

    /** @var array<string, string|null> */
    private array $variablesInitiales = [];

    #[Before]
    protected function preparer(): void
    {
        DoublureStripeApi::reinitialiser();
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::ensureKernelShutdown();
    }

    #[After]
    protected function restaurer(): void
    {
        DoublureStripeApi::reinitialiser();
        foreach ($this->variablesInitiales as $nom => $valeur) {
            if (null === $valeur) {
                unset($_SERVER[$nom], $_ENV[$nom]);
            } else {
                $_SERVER[$nom] = $_ENV[$nom] = $valeur;
            }
        }
        $this->variablesInitiales = [];
    }

    private function definir(string $nom, string $valeur): void
    {
        $this->variablesInitiales[$nom] ??= $_SERVER[$nom] ?? null;
        $_SERVER[$nom] = $_ENV[$nom] = $valeur;
    }

    private function client(string $passerelle = 'stripe'): KernelBrowser
    {
        $this->definir('PAYMENT_GATEWAY', $passerelle);

        return static::createClient();
    }

    /**
     * @param array<string, mixed> $surcharge
     */
    private function evenement(string $commande, string $paymentIntent = 'pi_test_1', array $surcharge = []): string
    {
        return json_encode(array_replace([
            'id' => 'evt_test_1',
            'type' => 'checkout.session.completed',
            'livemode' => false,
            'data' => ['object' => [
                'id' => 'cs_test_a1', 'payment_intent' => $paymentIntent, 'amount_total' => 1_650_000, 'currency' => 'eur',
                'status' => 'complete', 'metadata' => ['commande' => $commande],
                'customer_details' => ['email' => 'cliente@example.com'],
            ]],
        ], $surcharge), \JSON_THROW_ON_ERROR);
    }

    private function poster(KernelBrowser $client, string $corps, ?string $secret = self::SECRET, ?int $t = null, string $type = 'application/json'): void
    {
        $t ??= time();
        $serveur = ['CONTENT_TYPE' => $type];
        if (null !== $secret) {
            $serveur['HTTP_STRIPE_SIGNATURE'] = \sprintf('t=%d,v1=%s', $t, hash_hmac('sha256', $t.'.'.$corps, $secret));
        }
        $client->request('POST', '/webhook/stripe', server: $serveur, content: $corps);
    }

    private function sessionDemarree(KernelBrowser $client): bool
    {
        // En test, Symfony attache toujours une session (mock) à la requête ; seule compte celle qui a été démarrée.
        return $client->getRequest()->hasSession() && $client->getRequest()->getSession()->isStarted();
    }

    private function commande(int $stock = 5): Order
    {
        return OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => $stock, 'priceInCents' => 1_650_000]), 1]])->enAttenteDePaiement()->create();
    }

    private function statut(Order $commande): string
    {
        return (string) static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    #[Test]
    public function unEvenementSigneRepond202EtPayeLaCommande(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 1_650_000);

        $this->poster($client, $this->evenement($uuid));

        self::assertResponseStatusCodeSame(202);
        self::assertSame('paid', $this->statut($commande));
        self::assertCount(1, DoublureStripeApi::$captures);
    }

    #[Test]
    public function unEvenementRejoueRepond202SansSecondePriseEnCompte(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 1_650_000);

        $this->poster($client, $this->evenement($uuid));
        $this->poster($client, $this->evenement($uuid));

        self::assertResponseStatusCodeSame(202);
        self::assertCount(1, DoublureStripeApi::$captures);
        self::assertSame([], DoublureStripeApi::$annulations);
    }

    #[Test]
    public function unEvenementNonSigneOuMalSigneRepond406SansRienChanger(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 1_650_000);
        $corps = $this->evenement($uuid);

        $this->poster($client, $corps, null);
        self::assertResponseStatusCodeSame(406);

        $this->poster($client, $corps, 'whsec_autre');
        self::assertResponseStatusCodeSame(406);

        $this->poster($client, $corps, self::SECRET, time() - 3600);
        self::assertResponseStatusCodeSame(406, 'Horodatage trop ancien : rejeu refusé.');

        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$lectures, 'Aucun appel à Stripe avant la signature.');
    }

    #[Test]
    public function leModeReelEstRejeteMemeSigne(): void
    {
        $client = $this->client();
        $commande = $this->commande();

        $this->poster($client, $this->evenement($commande->getId()->toRfc4122(), surcharge: ['livemode' => true]));

        self::assertResponseStatusCodeSame(406);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function uneRequeteQuiNEstPasUnPostJsonEstRejetee(): void
    {
        $client = $this->client();

        $this->poster($client, '{}', self::SECRET, null, 'text/plain');
        self::assertResponseStatusCodeSame(406);

        $client->request('GET', '/webhook/stripe');
        self::assertResponseStatusCodeSame(406);
    }

    #[Test]
    public function sansStripeActifLeWebhookRepond404MemeSigne(): void
    {
        $client = $this->client('fake');
        $commande = $this->commande();
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), 1_650_000);

        $this->poster($client, $this->evenement($commande->getId()->toRfc4122()));

        self::assertResponseStatusCodeSame(404);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function unTypeNonEcouteRepond202EtNeChangeRien(): void
    {
        $client = $this->client();
        $commande = $this->commande();

        $this->poster($client, $this->evenement($commande->getId()->toRfc4122(), surcharge: ['type' => 'charge.succeeded']));

        self::assertResponseStatusCodeSame(202);
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$lectures);
    }

    #[Test]
    public function unEchecDeRemboursementSigneRepond202SansChangerLaCommande(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $corps = json_encode([
            'id' => 'evt_test_9', 'type' => 'refund.failed', 'livemode' => false,
            'data' => ['object' => [
                'id' => 're_test_1', 'payment_intent' => 'pi_test_1', 'amount' => 1_650_000, 'currency' => 'eur', 'status' => 'failed',
                'metadata' => ['commande' => $commande->getId()->toRfc4122()],
            ]],
        ], \JSON_THROW_ON_ERROR);

        $this->poster($client, $corps);

        self::assertResponseStatusCodeSame(202);
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$remboursements);
        self::assertSame([], DoublureStripeApi::$lectures, 'Aucune lecture : le journal suffit.');
    }

    /**
     * @param array<string, mixed> $surcharge
     */
    private function evenementDeRemboursement(string $commande, string $type = 'refund.failed', string $statut = 'failed', array $surcharge = []): string
    {
        return json_encode(array_replace([
            'id' => 'evt_test_9', 'type' => $type, 'livemode' => false,
            'data' => ['object' => [
                'id' => 're_test_1', 'payment_intent' => 'pi_test_1', 'amount' => 1_650_000, 'currency' => 'eur', 'status' => $statut,
                'metadata' => ['commande' => $commande],
            ]],
        ], $surcharge), \JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function unEchecDeRemboursementNonSigneOuMalSigneRepond406(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $corps = $this->evenementDeRemboursement($commande->getId()->toRfc4122());

        $this->poster($client, $corps, secret: null);
        self::assertResponseStatusCodeSame(406, 'Sans signature.');
        $this->poster($client, $corps, secret: 'whsec_autre');
        self::assertResponseStatusCodeSame(406, 'Mauvais secret.');

        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$remboursements);
    }

    #[Test]
    public function unEchecDeRemboursementEnModeReelRepond406MemeSigne(): void
    {
        $client = $this->client();
        $commande = $this->commande();

        $this->poster($client, $this->evenementDeRemboursement($commande->getId()->toRfc4122(), surcharge: ['livemode' => true]));

        self::assertResponseStatusCodeSame(406);
    }

    #[Test]
    public function unEchecDeRemboursementPourUneCommandeInconnueRepond202SansAucunAppelAStripe(): void
    {
        $client = $this->client();

        $this->poster($client, $this->evenementDeRemboursement('0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b'));

        self::assertResponseStatusCodeSame(202);
        self::assertSame([], DoublureStripeApi::$lectures);
        self::assertSame([], DoublureStripeApi::$remboursements);
        self::assertSame([], DoublureStripeApi::$captures);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function misesAJourDeRemboursement(): iterable
    {
        foreach (['charge.refund.updated', 'refund.updated'] as $type) {
            foreach (['succeeded', 'pending', 'canceled', 'requires_action', 'failed'] as $statut) {
                yield $type.' '.$statut => [$type, $statut];
            }
        }
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('misesAJourDeRemboursement')]
    public function uneMiseAJourDeRemboursementRepond202QuelQueSoitLeStatutSansRienChanger(string $type, string $statut): void
    {
        $client = $this->client();
        $commande = $this->commande();

        $this->poster($client, $this->evenementDeRemboursement($commande->getId()->toRfc4122(), $type, $statut));

        self::assertResponseStatusCodeSame(202);
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$remboursements);
        self::assertSame([], DoublureStripeApi::$lectures);
    }

    #[Test]
    public function uneSessionExpireeRepond202EtLaCommandeResteEnAttente(): void
    {
        $client = $this->client();
        $commande = $this->commande();

        $this->poster($client, $this->evenement($commande->getId()->toRfc4122(), surcharge: ['type' => 'checkout.session.expired']));

        self::assertResponseStatusCodeSame(202);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function unPaymentIntentIllisibleRepondUneErreurPourQueStripeRenvoieLEvenement(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        DoublureStripeApi::$echecLecture = new \App\Exception\StripeApiException(0);

        $this->poster($client, $this->evenement($commande->getId()->toRfc4122()));

        self::assertResponseStatusCodeSame(500);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function laReponseNePoseNiCookieNiSession(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), 1_650_000);

        $this->poster($client, $this->evenement($commande->getId()->toRfc4122()));
        self::assertResponseStatusCodeSame(202);
        self::assertSame([], $client->getResponse()->headers->getCookies());
        self::assertFalse($client->getResponse()->headers->has('Set-Cookie'));
        self::assertFalse($this->sessionDemarree($client), 'Pare-feu sans état : la session n\'est jamais démarrée.');

        $this->poster($client, '{}', null);
        self::assertResponseStatusCodeSame(406);
        self::assertSame([], $client->getResponse()->headers->getCookies());
        self::assertFalse($this->sessionDemarree($client));
    }

    #[Test]
    public function auDelaDe120RequetesParMinuteLaReponseEst429AvecRetryAfter(): void
    {
        $client = $this->client();
        $client->disableReboot();

        for ($i = 1; $i <= 120; ++$i) {
            $this->poster($client, '{}', null);
            self::assertResponseStatusCodeSame(406, \sprintf('Requête %d : encore dans la limite.', $i));
        }

        $this->poster($client, '{}', null);
        self::assertResponseStatusCodeSame(429);
        self::assertGreaterThanOrEqual(1, (int) $client->getResponse()->headers->get('Retry-After'));
        self::assertSame([], $client->getResponse()->headers->getCookies());
    }

    /**
     * @return array{0: Order, 1: \App\Entity\User, 2: string, 3: \App\Entity\Product}
     */
    private function commandeDeLaCliente(KernelBrowser $client): array
    {
        $cliente = \App\Factory\UserFactory::createOne();
        $client->loginUser($cliente);
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_650_000]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->enAttenteDePaiement()->create(['user' => $cliente]);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 1_650_000);
        DoublureStripeApi::session('cs_test_a1', $uuid, 'pi_test_1');

        return [$commande, $cliente, $uuid, $produit];
    }

    private function stock(\App\Entity\Product $produit): int
    {
        return (int) static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    #[Test]
    public function leWebhookPuisLaPageDeRetourNeCapturentQuUneFoisEtNEnvoientQuUnEmail(): void
    {
        $client = $this->client();
        [$commande, , $uuid, $produit] = $this->commandeDeLaCliente($client);

        $this->poster($client, $this->evenement($uuid));
        self::assertResponseStatusCodeSame(202);
        self::assertEmailCount(1, message: 'Le webhook paie : un email.');

        $client->request('GET', \sprintf('/commande/%s/paiement-termine?session_id=cs_test_a1', $uuid));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'Votre paiement est confirmé');
        self::assertEmailCount(0, message: 'Le retour ne renvoie rien : commande déjà payée.');

        self::assertSame('paid', $this->statut($commande));
        self::assertCount(1, DoublureStripeApi::$captures);
        self::assertSame([], DoublureStripeApi::$annulations);
        self::assertSame(4, $this->stock($produit));
    }

    #[Test]
    public function laPageDeRetourPuisLeWebhookNeCapturentQuUneFoisEtNEnvoientQuUnEmail(): void
    {
        $client = $this->client();
        [$commande, , $uuid, $produit] = $this->commandeDeLaCliente($client);

        $client->request('GET', \sprintf('/commande/%s/paiement-termine?session_id=cs_test_a1', $uuid));
        self::assertResponseIsSuccessful();
        self::assertEmailCount(1, message: 'Le retour paie : un email.');

        $this->poster($client, $this->evenement($uuid));
        self::assertResponseStatusCodeSame(202);
        self::assertEmailCount(0, message: 'Le webhook rejoué ne renvoie rien.');

        self::assertSame('paid', $this->statut($commande));
        self::assertCount(1, DoublureStripeApi::$captures);
        self::assertSame([], DoublureStripeApi::$annulations, 'Même PaymentIntent : rien à libérer.');
        self::assertSame(4, $this->stock($produit));
    }

    #[Test]
    public function unPaiementSimuleDejaFaitPuisUnWebhookStripeLiberentLAutorisationSansDoublerLeStock(): void
    {
        $client = $this->client();
        [$commande, , $uuid, $produit] = $this->commandeDeLaCliente($client);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::getContainer()->get(\App\Service\OrderPaymentService::class)->payer($em->find(Order::class, $commande->getId()));
        $em->clear();

        $this->poster($client, $this->evenement($uuid));

        self::assertResponseStatusCodeSame(202);
        self::assertSame('paid', $this->statut($commande));
        self::assertSame('fake', $em->getConnection()->fetchOne('SELECT payment_gateway FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]));
        self::assertSame([], DoublureStripeApi::$captures);
        self::assertCount(1, DoublureStripeApi::$annulations);
        self::assertSame(4, $this->stock($produit));
    }

    #[Test]
    public function uneSessionExpireeSurUneCommandePayeeRepond202EtNeChangeRien(): void
    {
        $client = $this->client();
        [$commande, , $uuid, $produit] = $this->commandeDeLaCliente($client);
        $this->poster($client, $this->evenement($uuid));
        self::assertSame('paid', $this->statut($commande));
        $lectures = DoublureStripeApi::$lectures;

        $this->poster($client, $this->evenement($uuid, surcharge: ['id' => 'evt_test_2', 'type' => 'checkout.session.expired']));

        self::assertResponseStatusCodeSame(202);
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(4, $this->stock($produit));
        self::assertSame($lectures, DoublureStripeApi::$lectures);
        self::assertSame([], DoublureStripeApi::$annulations);
    }

    #[Test]
    public function unCorpsRedecodeEtReencodeApresSignatureEstRejete(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 1_650_000);
        $compact = $this->evenement($uuid);
        $indente = json_encode(json_decode($compact, true), \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR);
        $t = time();

        $client->request('POST', '/webhook/stripe', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => \sprintf('t=%d,v1=%s', $t, hash_hmac('sha256', $t.'.'.$compact, self::SECRET)),
        ], content: $indente);

        self::assertResponseStatusCodeSame(406);
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$lectures);
    }

    #[Test]
    public function unCorpsVideOuNonJsonSigneRepond406(): void
    {
        $client = $this->client();

        $this->poster($client, '');
        self::assertResponseStatusCodeSame(406);
        $this->poster($client, '', null);
        self::assertResponseStatusCodeSame(406);
        $this->poster($client, 'ceci n\'est pas du JSON');
        self::assertResponseStatusCodeSame(406);
        self::assertSame([], DoublureStripeApi::$lectures);
    }

    #[Test]
    public function unUuidDeCommandeInexistantOuUneMetadonneeAbsenteRepond202SansAucunAppelAStripe(): void
    {
        $client = $this->client();

        $this->poster($client, $this->evenement('0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b'));
        self::assertResponseStatusCodeSame(202);

        $sans = json_decode($this->evenement('0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b'), true);
        unset($sans['data']['object']['metadata']);
        $this->poster($client, json_encode($sans, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(202);

        self::assertSame([], DoublureStripeApi::$lectures);
        self::assertSame([], DoublureStripeApi::$captures);
        self::assertSame([], DoublureStripeApi::$annulations);
    }

    #[Test]
    public function laChargeUtileNEstQuUnSignalLeMontantLaDeviseEtLeTypeJsonSontSansEffet(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 1_650_000);

        // Montant en chaîne, devise en majuscules : ignorés par la minimisation, l'API fait foi.
        $this->poster($client, $this->evenement($uuid, surcharge: ['data' => ['object' => [
            'id' => 'cs_test_a1', 'payment_intent' => 'pi_test_1', 'amount_total' => '1', 'currency' => 'EUR',
            'status' => 'complete', 'metadata' => ['commande' => $uuid],
        ]]]));

        self::assertResponseStatusCodeSame(202);
        self::assertSame('paid', $this->statut($commande));
    }

    #[Test]
    public function unPaymentIntentDeMontantDifferentNeDeclencheAucunPaiementMemeSiLaChargeAnnonceLeBonTotal(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 100);

        $this->poster($client, $this->evenement($uuid));

        self::assertResponseStatusCodeSame(202);
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$captures);
        self::assertCount(1, DoublureStripeApi::$annulations);
    }

    #[Test]
    public function laRouteSousUnPrefixeDeLangueNExistePas(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 1_650_000);

        foreach (['/en/webhook/stripe', '/ja/webhook/stripe', '/fr/webhook/stripe'] as $chemin) {
            $corps = $this->evenement($uuid);
            $t = time();
            $client->request('POST', $chemin, server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => \sprintf('t=%d,v1=%s', $t, hash_hmac('sha256', $t.'.'.$corps, self::SECRET)),
            ], content: $corps);

            self::assertResponseStatusCodeSame(404, $chemin);
        }
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function unGetMemeAvecUneSignatureValideNeTraiteRien(): void
    {
        $client = $this->client();
        $commande = $this->commande();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 1_650_000);
        $corps = $this->evenement($uuid);
        $t = time();

        foreach (['GET', 'PUT', 'DELETE'] as $methode) {
            $client->request($methode, '/webhook/stripe', server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => \sprintf('t=%d,v1=%s', $t, hash_hmac('sha256', $t.'.'.$corps, self::SECRET)),
            ], content: $corps);

            self::assertResponseStatusCodeSame(406, $methode);
        }
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$lectures);
    }
}
