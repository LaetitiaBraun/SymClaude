<?php

declare(strict_types=1);

namespace App\Tests\Integration\Paiement;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\RefundOutcome;
use App\Exception\StripeApiException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\PasserelleDePaiement;
use App\Payment\Stripe\StripePaymentGateway;
use App\Service\OrderRefundService;
use App\Tests\Functional\Paiement\DoublureStripeApi;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Processor\PsrLogMessageProcessor;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Remboursement réel par Stripe (ADR 0013 § 7) : transition `refund` sous verrou, passerelle de la commande, remise en
 * stock, refus. L'API Stripe est doublée (`DoublureStripeApi`) : aucun appel réseau.
 */
#[CoversClass(StripePaymentGateway::class)]
#[CoversClass(PasserelleDePaiement::class)]
#[CoversClass(OrderRefundService::class)]
final class RemboursementStripeTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Before]
    #[After]
    protected function reinitialiserLaDoublure(): void
    {
        DoublureStripeApi::reinitialiser();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Commande payée ou expédiée dont le paiement a été encaissé par la passerelle donnée (colonnes posées en SQL :
     * les fabriques jouent le workflow sans contexte de paiement).
     *
     * @return array{0: Order, 1: Product}
     */
    private function commande(bool $expediee, ?string $passerelle = 'stripe', int $stock = 1): array
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => $stock, 'priceInCents' => 1_650_000]);
        $fabrique = OrderFactory::new()->avecLignes([[$produit, 2]]);
        $commande = ($expediee ? $fabrique->expediee() : $fabrique->payee())->create();
        $reference = null === $passerelle ? null : ('stripe' === $passerelle ? 'pi_test_1' : 'SIMU-PAY-'.$commande->getId()->toRfc4122());
        $this->em()->getConnection()->executeStatement(
            'UPDATE customer_order SET payment_gateway = :g, payment_reference = :r WHERE id = :id',
            ['g' => $passerelle, 'r' => $reference, 'id' => $commande->getId()->toBinary()],
        );
        if ('stripe' === $passerelle) {
            DoublureStripeApi::capture('pi_test_1', $commande->getId()->toRfc4122(), $commande->getTotalInCents());
        }
        $this->em()->clear();

        return [$commande, $produit];
    }

    /** @return array<string, mixed> */
    private function ligne(Order $commande): array
    {
        return $this->em()->getConnection()->fetchAssociative('SELECT status, refund_reference, refunded_at FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]) ?: [];
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    private function rembourser(Order $commande): RefundOutcome
    {
        return self::getContainer()->get(OrderRefundService::class)->rembourser($this->em()->find(Order::class, $commande->getId()));
    }

    #[Test]
    public function unRemboursementStripeDepuisPayeeEnregistreLaReferenceEtRemetEnStock(): void
    {
        [$commande, $produit] = $this->commande(expediee: false);

        self::assertSame(RefundOutcome::Refunded, $this->rembourser($commande));

        self::assertCount(1, DoublureStripeApi::$remboursements);
        self::assertSame(
            ['id' => 'pi_test_1', 'cle' => 'refund-'.$commande->getId()->toRfc4122(), 'commande' => $commande->getId()->toRfc4122()],
            DoublureStripeApi::$remboursements[0],
        );
        $ligne = $this->ligne($commande);
        self::assertSame('refunded', $ligne['status']);
        self::assertSame('re_test_0', $ligne['refund_reference']);
        self::assertNotNull($ligne['refunded_at']);
        self::assertSame(3, $this->stock($produit), 'Une commande payée remboursée remet les pianos en stock.');
    }

    #[Test]
    public function unRemboursementStripeDepuisExpedieeNeRemetPasEnStock(): void
    {
        [$commande, $produit] = $this->commande(expediee: true);

        self::assertSame(RefundOutcome::Refunded, $this->rembourser($commande));

        self::assertSame('refunded', $this->ligne($commande)['status']);
        self::assertSame(1, $this->stock($produit));
        self::assertCount(1, DoublureStripeApi::$remboursements);
    }

    #[Test]
    public function unRemboursementEnAttenteChezStripeEstAccepte(): void
    {
        [$commande] = $this->commande(expediee: false);
        DoublureStripeApi::$statutRemboursement = 'pending';

        self::assertSame(RefundOutcome::Refunded, $this->rembourser($commande));
    }

    /**
     * @return iterable<string, array{callable(): void}>
     */
    public static function echecs(): iterable
    {
        yield 'refus certain (4xx)' => [static function (): void {
            DoublureStripeApi::$echecRemboursement = new StripeApiException(400, 'charge_already_refunded');
        }];
        yield 'issue incertaine (5xx)' => [static function (): void {
            DoublureStripeApi::$echecRemboursement = new StripeApiException(503);
        }];
        yield 'délai dépassé' => [static function (): void {
            DoublureStripeApi::$echecRemboursement = new StripeApiException(0);
        }];
        foreach (['failed', 'canceled', 'requires_action'] as $statut) {
            yield 'statut '.$statut => [static function () use ($statut): void {
                DoublureStripeApi::$statutRemboursement = $statut;
            }];
        }
    }

    /**
     * @param callable(): void $provoquer
     */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('echecs')]
    public function unRefusLaisseLaCommandeEtLeStockInchangesEtLEntityManagerUtilisable(callable $provoquer): void
    {
        [$commande, $produit] = $this->commande(expediee: false);
        $provoquer();

        self::assertSame(RefundOutcome::GatewayRefused, $this->rembourser($commande));

        $ligne = $this->ligne($commande);
        self::assertSame('paid', $ligne['status'], 'L\'état ne doit pas changer.');
        self::assertNull($ligne['refund_reference']);
        self::assertNull($ligne['refunded_at']);
        self::assertSame(1, $this->stock($produit));
        self::assertTrue($this->em()->isOpen());
        self::assertNotNull($this->em()->find(Order::class, $commande->getId()));
    }

    #[Test]
    public function unNouvelEssaiApresUnRefusReutiliseLaMemeCleDIdempotence(): void
    {
        [$commande] = $this->commande(expediee: false);
        DoublureStripeApi::$echecRemboursement = new StripeApiException(503);
        self::assertSame(RefundOutcome::GatewayRefused, $this->rembourser($commande));

        DoublureStripeApi::$echecRemboursement = null;
        self::assertSame(RefundOutcome::Refunded, $this->rembourser($commande));

        self::assertCount(2, DoublureStripeApi::$remboursements);
        self::assertSame(DoublureStripeApi::$remboursements[0]['cle'], DoublureStripeApi::$remboursements[1]['cle']);
        self::assertSame('refunded', $this->ligne($commande)['status']);
    }

    #[Test]
    public function uneCommandePayeeEnSimulationEstRembourseeParLaPasserelleSimuleeMemeSiStripeEstActive(): void
    {
        $_ENV['PAYMENT_GATEWAY'] = $_SERVER['PAYMENT_GATEWAY'] = 'stripe';
        try {
            [$commande] = $this->commande(expediee: false, passerelle: 'fake');

            self::assertSame(RefundOutcome::Refunded, $this->rembourser($commande));

            self::assertSame([], DoublureStripeApi::$remboursements, 'Aucun appel à Stripe : aucun argent à rendre.');
            self::assertStringStartsWith('SIMU-RB-', (string) $this->ligne($commande)['refund_reference']);
        } finally {
            $_ENV['PAYMENT_GATEWAY'] = $_SERVER['PAYMENT_GATEWAY'] = 'fake';
        }
    }

    #[Test]
    public function uneAncienneCommandeSansPasserelleEstRembourseeEnSimulation(): void
    {
        [$commande] = $this->commande(expediee: false, passerelle: null);

        self::assertSame(RefundOutcome::Refunded, $this->rembourser($commande));

        self::assertSame([], DoublureStripeApi::$remboursements);
        self::assertStringStartsWith('SIMU-RB-', (string) $this->ligne($commande)['refund_reference']);
    }

    #[Test]
    public function uneCommandeStripeEstRembourseeParStripeMemeQuandLaSimulationEstLaPasserelleActive(): void
    {
        // Passerelle active = fake (valeur de test) ; la commande, encaissée par Stripe, va chez Stripe.
        [$commande] = $this->commande(expediee: false);

        self::assertSame(RefundOutcome::Refunded, $this->rembourser($commande));

        self::assertCount(1, DoublureStripeApi::$remboursements);
        self::assertStringStartsWith('re_', (string) $this->ligne($commande)['refund_reference']);
    }

    #[Test]
    public function uneCommandeStripeSansReferenceDePaiementEstRefuseeProprementSansAppelNiEmail(): void
    {
        [$commande, $produit] = $this->commande(expediee: false);
        $this->em()->getConnection()->executeStatement('UPDATE customer_order SET payment_reference = NULL WHERE id = :id', ['id' => $commande->getId()->toBinary()]);

        self::assertSame(RefundOutcome::GatewayRefused, $this->rembourser($commande));

        self::assertSame([], DoublureStripeApi::$remboursements, 'Aucun appel à Stripe sans PaymentIntent.');
        self::assertSame('paid', $this->ligne($commande)['status']);
        self::assertSame(1, $this->stock($produit));
        self::assertEmailCount(0);
        self::assertTrue($this->em()->isOpen());
    }

    #[Test]
    public function unRefusNeJournaliseNiEmailNiNomDeLaCliente(): void
    {
        [$commande] = $this->commande(expediee: false);
        $gestionnaire = new TestHandler();
        $gestionnaire->pushProcessor(new PsrLogMessageProcessor());
        self::getContainer()->get('logger')->pushHandler($gestionnaire);
        $cliente = $this->em()->find(Order::class, $commande->getId())->getUser();
        $email = $cliente->getEmail();
        DoublureStripeApi::$echecRemboursement = new StripeApiException(400, 'charge_already_refunded');

        self::assertSame(RefundOutcome::GatewayRefused, $this->rembourser($commande));

        $enregistrements = $gestionnaire->getRecords();
        self::assertNotSame([], $enregistrements);
        foreach ($enregistrements as $enregistrement) {
            $texte = $enregistrement->message.json_encode($enregistrement->context, \JSON_PARTIAL_OUTPUT_ON_ERROR);
            self::assertStringNotContainsString($email, $texte, 'Aucun email dans les journaux.');
            self::assertStringNotContainsString('@', $texte);
        }
    }
}
