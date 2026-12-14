<?php

declare(strict_types=1);

namespace App\Tests\Functional\Paiement;

use App\Controller\CommandePaiementController;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\Langue;
use App\Exception\StripeApiException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\Stripe\ReconciliationRetourStripe;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Page de retour de Stripe avec réconciliation par l'API (ADR 0013 § 5, option B) : rien n'est cru sur parole, seule
 * la session relue chez Stripe fait foi ; le même traitement idempotent que le webhook est appliqué.
 */
#[CoversClass(CommandePaiementController::class)]
#[CoversClass(ReconciliationRetourStripe::class)]
final class RetourDuPaiementStripeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /** @var array<string, string|null> */
    private array $variablesInitiales = [];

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

    /**
     * @return array{0: KernelBrowser, 1: Order, 2: User}
     */
    private function preparer(int $stock = 5, int $quantite = 1, string $locale = 'fr'): array
    {
        DoublureStripeApi::reinitialiser();
        $this->variablesInitiales['PAYMENT_GATEWAY'] ??= $_SERVER['PAYMENT_GATEWAY'] ?? null;
        $_SERVER['PAYMENT_GATEWAY'] = $_ENV['PAYMENT_GATEWAY'] = 'stripe';

        $client = static::createClient();
        $cliente = UserFactory::createOne();
        $client->loginUser($cliente);
        $commande = OrderFactory::new()
            ->avecLignes([[ProductFactory::createOne(['stock' => $stock, 'priceInCents' => 1_650_000]), $quantite]])
            ->enAttenteDePaiement()
            ->create(['user' => $cliente, 'locale' => Langue::from($locale)]);

        return [$client, $commande, $cliente];
    }

    private function statut(Order $commande): string
    {
        return (string) static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    private function retour(KernelBrowser $client, Order $commande, ?string $session, string $prefixe = ''): void
    {
        $url = \sprintf('%s/commande/%s/paiement-termine', $prefixe, $commande->getId()->toRfc4122());
        $client->request('GET', null === $session ? $url : $url.'?session_id='.rawurlencode($session));
    }

    #[Test]
    public function laSessionPayeeReleeParLApiPayeLaCommandeEtAfficheLaConfirmation(): void
    {
        [$client, $commande] = $this->preparer(quantite: 2);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $commande->getTotalInCents());
        DoublureStripeApi::session('cs_test_a1', $uuid, 'pi_test_1');

        $this->retour($client, $commande, 'cs_test_a1');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'Votre paiement est confirmé');
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(['cs_test_a1', 'pi_test_1'], DoublureStripeApi::$lectures);
        self::assertCount(1, DoublureStripeApi::$captures);
    }

    #[Test]
    public function leRetourApresLeWebhookNeCapturePasUneSecondeFoisEtNeRelitRien(): void
    {
        [$client, $commande] = $this->preparer();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $commande->getTotalInCents());
        DoublureStripeApi::session('cs_test_a1', $uuid, 'pi_test_1');

        $this->retour($client, $commande, 'cs_test_a1');
        $lectures = DoublureStripeApi::$lectures;
        $this->retour($client, $commande, 'cs_test_a1');

        self::assertSelectorTextContains('[role=status]', 'Votre paiement est confirmé');
        self::assertCount(1, DoublureStripeApi::$captures);
        self::assertSame($lectures, DoublureStripeApi::$lectures, 'Commande déjà payée : pas d\'appel réseau à chaque affichage.');
    }

    #[Test]
    public function uneSessionDUneAutreCommandeEstIgnoree(): void
    {
        [$client, $commande] = $this->preparer();
        $autre = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_650_000]), 1]])->enAttenteDePaiement()->create();
        DoublureStripeApi::autoriser('pi_test_autre', $autre->getId()->toRfc4122(), $autre->getTotalInCents());
        DoublureStripeApi::session('cs_test_autre', $autre->getId()->toRfc4122(), 'pi_test_autre');

        $this->retour($client, $commande, 'cs_test_autre');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'en cours de confirmation');
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame('pending_payment', $this->statut($autre));
        self::assertSame([], DoublureStripeApi::$captures);
        self::assertSame(['cs_test_autre'], DoublureStripeApi::$lectures, 'Seule la session est lue, jamais son PaymentIntent.');
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function sessionsInvalides(): iterable
    {
        yield 'absente' => [null];
        yield 'vide' => [''];
        yield 'mode réel' => ['cs_live_a1'];
        yield 'mauvais préfixe' => ['pi_test_1'];
        yield 'caractères interdits' => ['cs_test_../../x'];
        yield 'injection de paramètre' => ['cs_test_a1?expand=x'];
    }

    #[Test]
    #[DataProvider('sessionsInvalides')]
    public function unSessionIdAbsentOuMalFormeEstIgnoreSansAppelAStripe(?string $session): void
    {
        [$client, $commande] = $this->preparer();

        $this->retour($client, $commande, $session);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'en cours de confirmation');
        self::assertSame([], DoublureStripeApi::$lectures);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function unSessionIdEnTableauEstIgnore(): void
    {
        [$client, $commande] = $this->preparer();

        $client->request('GET', \sprintf('/commande/%s/paiement-termine?session_id[]=cs_test_a1', $commande->getId()->toRfc4122()));

        self::assertResponseIsSuccessful();
        self::assertSame([], DoublureStripeApi::$lectures);
    }

    #[Test]
    public function uneSessionEncoreOuverteNeDeclencheRien(): void
    {
        [$client, $commande] = $this->preparer();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $commande->getTotalInCents());
        DoublureStripeApi::session('cs_test_a1', $uuid, null, 'open');

        $this->retour($client, $commande, 'cs_test_a1');

        self::assertSelectorTextContains('[role=status]', 'en cours de confirmation');
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$captures);
    }

    #[Test]
    public function stripeInjoignableAfficheLAttenteSansErreur(): void
    {
        [$client, $commande] = $this->preparer();
        DoublureStripeApi::$echecLecture = new StripeApiException(0);

        $this->retour($client, $commande, 'cs_test_a1');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'en cours de confirmation');
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function uneCaptureRefuseeAfficheUnMessageDeRefusEtLaCommandeResteEnAttente(): void
    {
        [$client, $commande] = $this->preparer(quantite: 2);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $commande->getTotalInCents());
        DoublureStripeApi::session('cs_test_a1', $uuid, 'pi_test_1');
        DoublureStripeApi::$echecCapture = new StripeApiException(402, 'card_declined');

        $this->retour($client, $commande, 'cs_test_a1');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'aucun montant n\'a été débité');
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function uneRuptureDeStockAnnuleLaCommandeEtLibereLAutorisation(): void
    {
        [$client, $commande] = $this->preparer(stock: 1, quantite: 2);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $commande->getTotalInCents());
        DoublureStripeApi::session('cs_test_a1', $uuid, 'pi_test_1');

        $this->retour($client, $commande, 'cs_test_a1');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'n\'est plus en attente de paiement');
        self::assertSame('cancelled', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$captures);
        self::assertCount(1, DoublureStripeApi::$annulations);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function langues(): iterable
    {
        yield 'fr' => ['fr', '', 'Votre paiement est confirmé'];
        yield 'en' => ['en', '/en', 'Your payment is confirmed'];
        yield 'ja' => ['ja', '/ja', 'お支払いが確認されました'];
    }

    #[Test]
    #[DataProvider('langues')]
    public function laConfirmationEstDansLaLangueDeLaPage(string $locale, string $prefixe, string $texte): void
    {
        [$client, $commande] = $this->preparer(locale: $locale);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $commande->getTotalInCents());
        DoublureStripeApi::session('cs_test_a1', $uuid, 'pi_test_1');

        $this->retour($client, $commande, 'cs_test_a1', $prefixe);

        self::assertSelectorTextContains('[role=status]', $texte);
    }

    #[Test]
    public function leMessageDeRefusEstTraduit(): void
    {
        foreach (['/en' => 'no amount has been charged', '/ja' => '請求は一切行われていません'] as $prefixe => $texte) {
            [$client, $commande] = $this->preparer(quantite: 1, locale: 'fr');
            $uuid = $commande->getId()->toRfc4122();
            DoublureStripeApi::autoriser('pi_test_1', $uuid, $commande->getTotalInCents());
            DoublureStripeApi::session('cs_test_a1', $uuid, 'pi_test_1');
            DoublureStripeApi::$echecCapture = new StripeApiException(402);

            $this->retour($client, $commande, 'cs_test_a1', $prefixe);

            self::assertSelectorTextContains('[role=status]', $texte);
            static::ensureKernelShutdown();
        }
    }

    #[Test]
    public function auDelaDeDixReconciliationsParMinuteLEtatEstAfficheSansAppelAStripe(): void
    {
        [$client, $commande] = $this->preparer();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $commande->getTotalInCents());
        DoublureStripeApi::session('cs_test_a1', $uuid, 'pi_test_1', 'open'); // Session non terminée : la commande reste en attente.

        for ($i = 0; $i < 12; ++$i) {
            $this->retour($client, $commande, 'cs_test_a1');
            self::assertResponseIsSuccessful('Jamais de 429 : l\'état est affiché.');
        }

        self::assertSelectorTextContains('[role=status]', 'en cours de confirmation');
        self::assertCount(10, DoublureStripeApi::$lectures, 'Dix lectures de la session, les suivantes sont limitées.');
    }

    /**
     * RÉGRESSION ATTENDUE (rouge tant que le code de production n'est pas corrigé) : `FORMAT_SESSION` se termine par `$`,
     * qui accepte un saut de ligne final en PCRE ; `?session_id=cs_test_a1%0A` déclenche donc un appel à l'API Stripe.
     */
    #[Test]
    public function unSessionIdTermineParUnSautDeLigneEstIgnoreSansAppelAStripe(): void
    {
        [$client, $commande] = $this->preparer();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $commande->getTotalInCents());
        DoublureStripeApi::session('cs_test_a1', $uuid, 'pi_test_1');

        $this->retour($client, $commande, "cs_test_a1\n");

        self::assertSame([], DoublureStripeApi::$lectures);
        self::assertSame('pending_payment', $this->statut($commande));
    }
}
