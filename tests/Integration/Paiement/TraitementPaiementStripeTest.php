<?php

declare(strict_types=1);

namespace App\Tests\Integration\Paiement;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\MotifAnnulation;
use App\Enum\PaymentOutcome;
use App\EventSubscriber\OrderCaptureSubscriber;
use App\Exception\StripeApiException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\Passerelle;
use App\Payment\Stripe\ResultatStripe;
use App\Payment\Stripe\TraitementEvenementStripe;
use App\Service\OrderPaymentService;
use App\Tests\Functional\Paiement\DoublureStripeApi;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Processor\PsrLogMessageProcessor;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Traitement d'un paiement Stripe (ADR 0013 § 4.1) : relecture du PaymentIntent, contrôles stricts, transition `pay`
 * sous verrou, capture dans la transaction, libération de l'autorisation. L'API Stripe est doublée : aucun réseau.
 */
#[CoversClass(TraitementEvenementStripe::class)]
#[CoversClass(OrderCaptureSubscriber::class)]
#[CoversClass(OrderPaymentService::class)]
final class TraitementPaiementStripeTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private ?string $quotaInitial = null;

    protected function setUp(): void
    {
        DoublureStripeApi::reinitialiser();
        $this->quotaInitial = $_ENV['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] ?? null;
    }

    #[After]
    protected function nettoyer(): void
    {
        DoublureStripeApi::reinitialiser();
        $valeur = $this->quotaInitial ?? '0';
        $_ENV['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = $_SERVER['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = $valeur;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function traitement(): TraitementEvenementStripe
    {
        return self::getContainer()->get(TraitementEvenementStripe::class);
    }

    /**
     * @return array{0: Order, 1: Product, 2: int} commande en attente, produit, total en centimes
     */
    private function commande(int $stock = 5, int $quantite = 1, int $prix = 1_650_000): array
    {
        self::bootKernel();
        $produit = ProductFactory::createOne(['stock' => $stock, 'priceInCents' => $prix]);
        $commande = OrderFactory::new()->avecLignes([[$produit, $quantite]])->enAttenteDePaiement()->create();

        return [$commande, $produit, $commande->getTotalInCents()];
    }

    private function statut(Order $commande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    /** @return array{payment_gateway: ?string, payment_reference: ?string} */
    private function paiement(Order $commande): array
    {
        return $this->em()->getConnection()->fetchAssociative('SELECT payment_gateway, payment_reference FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    private function traiter(Order $commande, string $pi): ResultatStripe
    {
        $this->em()->clear();

        return $this->traitement()->traiterSessionCompletee($commande->getId()->toRfc4122(), $pi);
    }

    #[Test]
    public function lePaiementNominalDecrementeLeStockCaptureUneFoisEtPoseLaReference(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 2);
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total);

        $resultat = $this->traiter($commande, 'pi_test_1');

        self::assertSame(ResultatStripe::Paye, $resultat);
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, $this->stock($produit));
        self::assertSame([['id' => 'pi_test_1', 'cle' => 'capture-pi_test_1']], DoublureStripeApi::$captures);
        self::assertSame([], DoublureStripeApi::$annulations);
        self::assertSame(['payment_gateway' => 'stripe', 'payment_reference' => 'pi_test_1'], $this->paiement($commande));
        self::assertEmailCount(1, message: 'L\'email de confirmation part dans la transaction du paiement.');
    }

    #[Test]
    public function unEvenementRejoueNeCaptureNiNeDecrementeUneSecondeFois(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 2);
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total);

        self::assertSame(ResultatStripe::Paye, $this->traiter($commande, 'pi_test_1'));
        self::assertSame(ResultatStripe::DejaPaye, $this->traiter($commande, 'pi_test_1'));

        self::assertCount(1, DoublureStripeApi::$captures, 'Une seule capture.');
        self::assertSame([], DoublureStripeApi::$annulations, 'Le rejeu ne libère rien : le paiement est acquis.');
        self::assertSame(3, $this->stock($produit));
        self::assertEmailCount(1);
    }

    #[Test]
    public function uneCommandeAnnuleeOuExpireeNEstPasPayeeEtLAutorisationEstLiberee(): void
    {
        foreach ([MotifAnnulation::Cliente, MotifAnnulation::Expiration, MotifAnnulation::Administration] as $i => $motif) {
            DoublureStripeApi::reinitialiser();
            self::bootKernel();
            $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_000]);
            $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->annulee($motif)->create();
            $pi = 'pi_test_annulee'.$i;
            DoublureStripeApi::autoriser($pi, $commande->getId()->toRfc4122(), 1_000);

            $resultat = $this->traiter($commande, $pi);

            self::assertSame(ResultatStripe::Libere, $resultat, $motif->value);
            self::assertSame('cancelled', $this->statut($commande));
            self::assertSame([], DoublureStripeApi::$captures, 'Aucune capture : aucun débit.');
            self::assertSame([['id' => $pi, 'cle' => 'cancel-'.$pi]], DoublureStripeApi::$annulations);
            self::assertSame(5, $this->stock($produit));
            self::assertSame(['payment_gateway' => null, 'payment_reference' => null], $this->paiement($commande));
        }
    }

    #[Test]
    public function uneRuptureDeStockAnnuleLaCommandeEtLibereLAutorisation(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 1, quantite: 2);
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total);

        $resultat = $this->traiter($commande, 'pi_test_1');

        self::assertSame(ResultatStripe::Libere, $resultat);
        self::assertSame('cancelled', $this->statut($commande));
        self::assertSame(1, $this->stock($produit), 'Stock intact (rollback).');
        self::assertSame([], DoublureStripeApi::$captures, 'La capture vient après le stock : jamais d\'argent pris.');
        self::assertCount(1, DoublureStripeApi::$annulations);
    }

    #[Test]
    public function unQuotaDeDemoDepasseLibereLAutorisationEtLaCommandeResteEnAttente(): void
    {
        $_ENV['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = $_SERVER['DEMO_QUOTA_EXEMPLAIRES_PAR_JOUR'] = '3';
        [$commande, $produit, $total] = $this->commande(stock: 10, quantite: 4);
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total);

        $resultat = $this->traiter($commande, 'pi_test_1');

        self::assertSame(ResultatStripe::Differe, $resultat);
        self::assertSame('pending_payment', $this->statut($commande), 'La commande reste payable.');
        self::assertSame(10, $this->stock($produit));
        self::assertSame([], DoublureStripeApi::$captures);
        self::assertCount(1, DoublureStripeApi::$annulations);
    }

    #[Test]
    public function unMontantUneDeviseOuUneMetadonneeFaussesNeDeclenchentAucuneTransition(): void
    {
        $cas = [
            'montant inférieur' => static fn (string $id, int $total) => DoublureStripeApi::autoriser('pi_test_1', $id, $total - 1),
            'montant supérieur' => static fn (string $id, int $total) => DoublureStripeApi::autoriser('pi_test_1', $id, $total + 1),
            'devise' => static fn (string $id, int $total) => DoublureStripeApi::autoriser('pi_test_1', $id, $total, 'usd'),
            'métadonnée d\'une autre commande' => static fn (string $id, int $total) => DoublureStripeApi::autoriser('pi_test_1', $id, $total, 'eur', '0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b'),
        ];

        foreach ($cas as $nom => $declarer) {
            DoublureStripeApi::reinitialiser();
            [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 1);
            $declarer($commande->getId()->toRfc4122(), $total);

            $resultat = $this->traiter($commande, 'pi_test_1');

            self::assertSame(ResultatStripe::Libere, $resultat, $nom);
            self::assertSame('pending_payment', $this->statut($commande), $nom);
            self::assertSame(5, $this->stock($produit), $nom);
            self::assertSame([], DoublureStripeApi::$captures, $nom);
            self::assertCount(1, DoublureStripeApi::$annulations, $nom);
        }
    }

    #[Test]
    public function uneCaptureRefuseeAnnuleToutEtLEntityManagerResteUtilisable(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 2);
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total);
        DoublureStripeApi::$echecCapture = new StripeApiException(402, 'card_declined');

        $resultat = $this->traiter($commande, 'pi_test_1');

        self::assertSame(ResultatStripe::Differe, $resultat);
        self::assertSame('pending_payment', $this->statut($commande), 'Transaction annulée : commande toujours payable.');
        self::assertSame(5, $this->stock($produit), 'Le stock décrémenté avant la capture est restitué par le rollback.');
        self::assertSame(['payment_gateway' => null, 'payment_reference' => null], $this->paiement($commande));
        self::assertEmailCount(0);

        $gestionnaire = self::getContainer()->get(ManagerRegistry::class)->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $gestionnaire);
        self::assertTrue($gestionnaire->isOpen(), 'L\'EntityManager a été réinitialisé après la transaction annulée.');
        self::assertNotNull($gestionnaire->find(Order::class, $commande->getId()));

        // La cliente peut payer de nouveau : la capture réussit au second essai.
        DoublureStripeApi::$echecCapture = null;
        self::assertSame(ResultatStripe::Paye, $this->traiter($commande, 'pi_test_1'));
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, $this->stock($produit));
    }

    #[Test]
    public function deuxSessionsSuccessivesPourLaMemeCommandeCapturentAvecDeuxClesDifferentes(): void
    {
        [$commande, , $total] = $this->commande(stock: 5, quantite: 1);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_A', $uuid, $total);
        DoublureStripeApi::autoriser('pi_test_B', $uuid, $total);
        DoublureStripeApi::$echecCapture = new StripeApiException(402, 'card_declined');

        // Première session : capture refusée. Seconde session : la capture ne doit pas rejouer la réponse de la première.
        self::assertSame(ResultatStripe::Differe, $this->traiter($commande, 'pi_test_A'));
        DoublureStripeApi::$echecCapture = null;
        self::assertSame(ResultatStripe::Paye, $this->traiter($commande, 'pi_test_B'));

        self::assertSame(['capture-pi_test_A', 'capture-pi_test_B'], array_column(DoublureStripeApi::$captures, 'cle'));
    }

    #[Test]
    public function uneCaptureReussieChezStripeMaisSignaleeEnEchecEstRejoueeApresRelecture(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 2);
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total);
        // Délai de lecture : Stripe a capturé, la réponse est perdue.
        DoublureStripeApi::$echecCapture = new StripeApiException(0);
        DoublureStripeApi::$captureAboutieMalgreEchec = true;

        self::assertSame(ResultatStripe::Paye, $this->traiter($commande, 'pi_test_1'));

        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, $this->stock($produit), 'Le stock est décrémenté par le rejeu.');
        self::assertSame(['payment_gateway' => 'stripe', 'payment_reference' => 'pi_test_1'], $this->paiement($commande));
        self::assertCount(1, DoublureStripeApi::$captures, 'Pas de seconde capture : le rejeu est marqué « déjà capturé ».');
        self::assertSame([], DoublureStripeApi::$annulations);
    }

    #[Test]
    public function uneCaptureIncertaineMaisNonAboutieLaisseLaCommandePayable(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 1);
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total);
        DoublureStripeApi::$echecCapture = new StripeApiException(503);

        self::assertSame(ResultatStripe::Differe, $this->traiter($commande, 'pi_test_1'));

        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertSame([], DoublureStripeApi::$annulations, 'Rien n\'est annulé : la cliente peut réessayer.');
    }

    #[Test]
    public function uneCaptureIncertaineDontLaRelectureEchoueRelanceLExceptionPourQueLeMessageSoitRejoue(): void
    {
        [$commande, , $total] = $this->commande();
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total);
        DoublureStripeApi::$echecCapture = new StripeApiException(0);
        DoublureStripeApi::$echecLectureApresCapture = new StripeApiException(503);

        $this->expectException(StripeApiException::class);

        try {
            $this->traiter($commande, 'pi_test_1');
        } finally {
            self::assertSame('pending_payment', $this->statut($commande));
        }
    }

    #[Test]
    public function uneCaptureDejaFaiteSansCommandePayeeNEstJamaisAnnuleeMaisRembourseeAutomatiquement(): void
    {
        [$commande, , $total] = $this->commande();
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_A', $uuid, $total);
        self::assertSame(ResultatStripe::Paye, $this->traiter($commande, 'pi_test_A'));
        // Une autre session déjà capturée pour une commande déjà payée avec un autre PaymentIntent.
        DoublureStripeApi::capture('pi_test_B', $uuid, $total);

        self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_B'));
        self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_B'), 'Un rejeu de l\'événement est sans danger.');

        self::assertSame([], DoublureStripeApi::$annulations, 'Un PaymentIntent capturé ne s\'annule pas : il est remboursé.');
        self::assertCount(2, DoublureStripeApi::$remboursements, 'Deux demandes, une seule clé d\'idempotence : un seul remboursement chez Stripe.');
        self::assertSame(['id' => 'pi_test_B', 'cle' => 'refund-pi_test_B', 'commande' => $uuid], DoublureStripeApi::$remboursements[0]);
        self::assertSame('refund-pi_test_B', DoublureStripeApi::$remboursements[1]['cle']);
        self::assertSame('paid', $this->statut($commande), 'La commande reste payée avec le premier PaymentIntent.');
        self::assertSame('pi_test_A', $this->paiement($commande)['payment_reference']);
    }

    #[Test]
    public function unPaymentIntentCaptureSurUneCommandeAnnuleeEstRembourseSansTransition(): void
    {
        self::bootKernel();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_650_000]), 1]])->annulee()->create();
        DoublureStripeApi::capture('pi_test_1', $commande->getId()->toRfc4122(), $commande->getTotalInCents());

        self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_1'));

        self::assertSame('cancelled', $this->statut($commande), 'Aucune transition de la commande.');
        self::assertCount(1, DoublureStripeApi::$remboursements);
        self::assertSame('refund-pi_test_1', DoublureStripeApi::$remboursements[0]['cle']);
    }

    #[Test]
    public function unRemboursementAutomatiqueEnEchecResteEnJournalCritiqueSansExceptionNiTransition(): void
    {
        self::bootKernel();
        $gestionnaire = new TestHandler();
        $gestionnaire->pushProcessor(new PsrLogMessageProcessor());
        self::getContainer()->get('logger')->pushHandler($gestionnaire);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_650_000]), 1]])->annulee()->create();
        DoublureStripeApi::capture('pi_test_1', $commande->getId()->toRfc4122(), $commande->getTotalInCents());
        DoublureStripeApi::$echecRemboursement = new StripeApiException(503);

        self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_1'));

        self::assertSame('cancelled', $this->statut($commande));
        $critiques = array_filter($gestionnaire->getRecords(), static fn ($r): bool => Level::Critical === $r->level);
        self::assertCount(1, $critiques);
        $enregistrement = array_values($critiques)[0];
        self::assertStringContainsString('pi_test_1', $enregistrement->message);
        self::assertStringContainsString($commande->getId()->toRfc4122(), $enregistrement->message);
        self::assertSame(StripeApiException::class, $enregistrement->context['exception']);
    }

    #[Test]
    public function uneRuptureDeStockSurUneCaptureDejaFaiteRembourseAuLieuDAnnuler(): void
    {
        [$commande, , $total] = $this->commande(stock: 0);
        DoublureStripeApi::capture('pi_test_1', $commande->getId()->toRfc4122(), $total);

        self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_1'));

        self::assertSame([], DoublureStripeApi::$annulations);
        self::assertCount(1, DoublureStripeApi::$remboursements);
        self::assertSame('cancelled', $this->statut($commande), 'La rupture de stock annule la commande comme avant.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function misesAJourSansEchec(): iterable
    {
        foreach (['charge.refund.updated', 'refund.updated'] as $type) {
            foreach (['succeeded', 'pending', 'canceled', 'requires_action'] as $statut) {
                yield $type.' '.$statut => [$type, $statut];
            }
        }
        yield 'statut absent' => ['charge.refund.updated', ''];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('misesAJourSansEchec')]
    public function uneMiseAJourDeRemboursementQuiNEstPasUnEchecNeJournalisePasEnCritique(string $type, string $statut): void
    {
        self::bootKernel();
        $gestionnaire = new TestHandler();
        self::getContainer()->get('logger')->pushHandler($gestionnaire);

        $this->traitement()->consume(new RemoteEvent($type, 'evt_3', ['objet' => 're_test_1', 'statut' => '' === $statut ? null : $statut]));

        self::assertFalse($gestionnaire->hasCriticalRecords());
        self::assertSame([], DoublureStripeApi::$remboursements);
    }

    #[Test]
    public function lesJournauxDeRemboursementAutomatiqueEtDEchecNeContiennentNiEmailNiNom(): void
    {
        self::bootKernel();
        $gestionnaire = new TestHandler();
        $gestionnaire->pushProcessor(new PsrLogMessageProcessor());
        self::getContainer()->get('logger')->pushHandler($gestionnaire);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_650_000]), 1]])->annulee()->create();
        $uuid = $commande->getId()->toRfc4122();
        $email = $commande->getUser()->getEmail();
        DoublureStripeApi::capture('pi_test_1', $uuid, $commande->getTotalInCents());

        $this->traiter($commande, 'pi_test_1'); // remboursement accepté : journal `warning`
        DoublureStripeApi::reinitialiser();
        DoublureStripeApi::capture('pi_test_2', $uuid, $commande->getTotalInCents());
        DoublureStripeApi::$echecRemboursement = new StripeApiException(503);
        $this->traiter($commande, 'pi_test_2'); // échec : journal `critical`
        $this->traitement()->consume(new RemoteEvent('refund.failed', 'evt_4', ['objet' => 're_test_1', 'payment_intent' => 'pi_test_1', 'commande' => $uuid, 'statut' => 'failed']));

        self::assertGreaterThanOrEqual(3, \count($gestionnaire->getRecords()));
        foreach ($gestionnaire->getRecords() as $enregistrement) {
            $texte = $enregistrement->message.json_encode($enregistrement->context, \JSON_PARTIAL_OUTPUT_ON_ERROR);
            self::assertStringNotContainsString((string) $email, $texte);
            self::assertStringNotContainsString('@', $texte);
        }
    }

    #[Test]
    public function unEvenementDEchecDeRemboursementEstJournaliseEnCritiqueSansChangerLEtat(): void
    {
        self::bootKernel();
        $gestionnaire = new TestHandler();
        $gestionnaire->pushProcessor(new PsrLogMessageProcessor());
        self::getContainer()->get('logger')->pushHandler($gestionnaire);
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1_650_000]), 1]])->remboursee()->create();
        $uuid = $commande->getId()->toRfc4122();

        foreach (['refund.failed', 'charge.refund.updated', 'refund.updated'] as $type) {
            $this->traitement()->consume(new RemoteEvent($type, 'evt_1', ['objet' => 're_test_1', 'payment_intent' => 'pi_test_1', 'commande' => $uuid, 'statut' => 'failed']));
        }
        // Une mise à jour qui n'est pas un échec n'alerte pas.
        $this->traitement()->consume(new RemoteEvent('charge.refund.updated', 'evt_2', ['objet' => 're_test_1', 'statut' => 'succeeded']));

        $critiques = array_values(array_filter($gestionnaire->getRecords(), static fn ($r): bool => Level::Critical === $r->level));
        self::assertCount(3, $critiques);
        self::assertStringContainsString('re_test_1', $critiques[0]->message);
        self::assertStringContainsString($uuid, $critiques[0]->message);
        self::assertStringContainsString('pi_test_1', $critiques[0]->message);
        self::assertSame('refunded', $this->statut($commande));
        self::assertSame([], DoublureStripeApi::$remboursements, 'Aucun nouveau remboursement automatique.');
        self::assertSame([], DoublureStripeApi::$lectures);
    }

    #[Test]
    public function uneCaptureDejaFaiteAuRejeuEstConsidereeAcquiseSansRecapturer(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 2);
        // Capturée chez Stripe lors d'un essai dont la transaction SQL a été annulée.
        DoublureStripeApi::capture('pi_test_1', $commande->getId()->toRfc4122(), $total);

        $resultat = $this->traiter($commande, 'pi_test_1');

        self::assertSame(ResultatStripe::Paye, $resultat);
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, $this->stock($produit));
        self::assertSame([], DoublureStripeApi::$captures, 'Pas de seconde capture.');
        self::assertSame('pi_test_1', $this->paiement($commande)['payment_reference']);
    }

    #[Test]
    public function uneCaptureDejaFaiteMaisUnMontantRecuDifferentEstIgnoree(): void
    {
        [$commande, , $total] = $this->commande();
        DoublureStripeApi::capture('pi_test_1', $commande->getId()->toRfc4122(), $total - 1);

        self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_1'), 'Le montant du PaymentIntent diffère du total : écart.');
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function uneDeuxiemeSessionPayeeEstLibereeSansToucherALaPremiere(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 1);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_A', $uuid, $total);
        DoublureStripeApi::autoriser('pi_test_B', $uuid, $total);

        self::assertSame(ResultatStripe::Paye, $this->traiter($commande, 'pi_test_A'));
        self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_B'));

        self::assertSame('pi_test_A', $this->paiement($commande)['payment_reference']);
        self::assertSame([['id' => 'pi_test_A', 'cle' => 'capture-pi_test_A']], DoublureStripeApi::$captures);
        self::assertSame([['id' => 'pi_test_B', 'cle' => 'cancel-pi_test_B']], DoublureStripeApi::$annulations);
        self::assertSame(4, $this->stock($produit), 'Un seul décrément.');
    }

    #[Test]
    public function unEchecDeLiberationNeBloquePasLeTraitement(): void
    {
        [$commande, , $total] = $this->commande();
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total + 5);
        DoublureStripeApi::$echecAnnulation = new StripeApiException(0);

        self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_1'));
        self::assertSame('pending_payment', $this->statut($commande));
    }

    #[Test]
    public function unPaymentIntentDuModeReelOuSansSuiteEstIgnore(): void
    {
        [$commande, $produit, $total] = $this->commande();
        $uuid = $commande->getId()->toRfc4122();

        DoublureStripeApi::$intents['pi_test_reel'] = new \App\Payment\Stripe\PaymentIntentStripe('pi_test_reel', 'requires_capture', $total, $total, 0, 'eur', $uuid, true);
        DoublureStripeApi::$intents['pi_test_annule'] = new \App\Payment\Stripe\PaymentIntentStripe('pi_test_annule', 'canceled', $total, 0, 0, 'eur', $uuid, false);
        DoublureStripeApi::$intents['pi_test_encours'] = new \App\Payment\Stripe\PaymentIntentStripe('pi_test_encours', 'requires_payment_method', $total, 0, 0, 'eur', $uuid, false);

        foreach (['pi_test_reel', 'pi_test_annule', 'pi_test_encours'] as $pi) {
            self::assertSame(ResultatStripe::Ignore, $this->traiter($commande, $pi), $pi);
        }
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertSame([], DoublureStripeApi::$captures);
        self::assertSame([], DoublureStripeApi::$annulations);
    }

    #[Test]
    public function uneCommandeInconnueOuUneMetadonneeInvalideNAppelleAucuneApi(): void
    {
        self::bootKernel();
        $traitement = $this->traitement();

        self::assertSame(ResultatStripe::Ignore, $traitement->traiterSessionCompletee('pas-un-uuid', 'pi_test_1'));
        self::assertSame(ResultatStripe::Ignore, $traitement->traiterSessionCompletee('0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b', 'pi_test_1'));
        self::assertSame(ResultatStripe::Ignore, $traitement->traiterSessionCompletee('0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b', 'cs_test_1'));
        self::assertSame(ResultatStripe::Ignore, $traitement->traiterSessionCompletee('', ''));
        self::assertSame([], DoublureStripeApi::$lectures);
    }

    #[Test]
    public function uneLectureImpossibleDuPaymentIntentRemonteLErreurPourUnNouvelEssai(): void
    {
        [$commande] = $this->commande();
        DoublureStripeApi::$echecLecture = new StripeApiException(0);

        $this->expectException(StripeApiException::class);
        $this->traiter($commande, 'pi_test_1');
    }

    #[Test]
    public function leConsommateurTraiteLeCompletedIgnoreLExpiredEtLesAutresEvenements(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 1);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $total);
        $charge = ['objet' => 'cs_test_a1', 'payment_intent' => 'pi_test_1', 'commande' => $uuid, 'montant' => $total, 'devise' => 'eur', 'statut' => 'complete'];
        $this->em()->clear();

        $this->traitement()->consume(new RemoteEvent('checkout.session.expired', 'evt_1', $charge));
        $this->traitement()->consume(new RemoteEvent('payment_intent.created', 'evt_2', $charge));
        self::assertSame('pending_payment', $this->statut($commande), 'expired et les types non écoutés ne changent rien.');
        self::assertSame([], DoublureStripeApi::$lectures);

        $this->traitement()->consume(new RemoteEvent('checkout.session.completed', 'evt_3', $charge));
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(4, $this->stock($produit));
    }

    #[Test]
    public function leConsommateurIgnoreUneChargeSansCommande(): void
    {
        self::bootKernel();

        $this->traitement()->consume(new RemoteEvent('checkout.session.completed', 'evt_1', ['objet' => 'cs_test_a1', 'payment_intent' => 'pi_test_1', 'commande' => null]));

        self::assertSame([], DoublureStripeApi::$lectures);
    }

    #[Test]
    public function leFauxPaiementSimuleEnregistreLaPasserelleSimuleeEtUneReferenceSimu(): void
    {
        [$commande] = $this->commande();
        $this->em()->clear();

        $resultat = self::getContainer()->get(OrderPaymentService::class)->payer($this->em()->find(Order::class, $commande->getId()));

        self::assertSame(PaymentOutcome::Paid, $resultat);
        self::assertSame(['payment_gateway' => Passerelle::Simulee->value, 'payment_reference' => 'SIMU-PAY-'.$commande->getId()->toRfc4122()], $this->paiement($commande));
        self::assertSame([], DoublureStripeApi::$captures, 'Aucune capture pour un paiement simulé.');
    }

    #[Test]
    public function uneDeviseEnMajusculesOuAbsenteDeLaReponseDeStripeEstUnEcart(): void
    {
        foreach (['EUR', 'Eur', 'usd', ''] as $devise) {
            DoublureStripeApi::reinitialiser();
            [$commande, $produit, $total] = $this->commande();
            DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total, $devise);

            self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_1'), \sprintf('Devise « %s » : comparaison stricte à « eur ».', $devise));
            self::assertSame('pending_payment', $this->statut($commande));
            self::assertSame(5, $this->stock($produit));
            self::assertSame([], DoublureStripeApi::$captures);
        }
    }

    #[Test]
    public function uneCommandeDejaPayeeEnSimuleNEstPasReprisePuisParStripeEtLAutorisationEstLiberee(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 1);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $total);

        $this->em()->clear();
        self::assertSame(PaymentOutcome::Paid, self::getContainer()->get(OrderPaymentService::class)->payer($this->em()->find(Order::class, $commande->getId())));

        self::assertSame(ResultatStripe::Libere, $this->traiter($commande, 'pi_test_1'));

        self::assertSame(['payment_gateway' => Passerelle::Simulee->value, 'payment_reference' => 'SIMU-PAY-'.$uuid], $this->paiement($commande), 'La passerelle et la référence posées une fois ne changent plus.');
        self::assertSame([], DoublureStripeApi::$captures, 'Aucun argent pris par Stripe.');
        self::assertSame([['id' => 'pi_test_1', 'cle' => 'cancel-pi_test_1']], DoublureStripeApi::$annulations);
        self::assertSame(4, $this->stock($produit), 'Un seul décrément.');
        self::assertEmailCount(1);
    }

    #[Test]
    public function uneCommandeDejaPayeeParStripeNEstPasRepriseParLePaiementSimule(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 1);
        DoublureStripeApi::autoriser('pi_test_1', $commande->getId()->toRfc4122(), $total);
        self::assertSame(ResultatStripe::Paye, $this->traiter($commande, 'pi_test_1'));

        $this->em()->clear();
        $resultat = self::getContainer()->get(OrderPaymentService::class)->payer($this->em()->find(Order::class, $commande->getId()));

        self::assertSame(PaymentOutcome::AlreadyProcessed, $resultat);
        self::assertSame(['payment_gateway' => 'stripe', 'payment_reference' => 'pi_test_1'], $this->paiement($commande));
        self::assertSame(4, $this->stock($produit));
        self::assertCount(1, DoublureStripeApi::$captures);
        self::assertEmailCount(1);
    }

    #[Test]
    public function uneSessionExpireeSurUneCommandePayeeNeChangeRien(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 1);
        $uuid = $commande->getId()->toRfc4122();
        DoublureStripeApi::autoriser('pi_test_1', $uuid, $total);
        self::assertSame(ResultatStripe::Paye, $this->traiter($commande, 'pi_test_1'));
        $lectures = DoublureStripeApi::$lectures;
        $this->em()->clear();

        $this->traitement()->consume(new RemoteEvent('checkout.session.expired', 'evt_exp', [
            'objet' => 'cs_test_a1', 'payment_intent' => 'pi_test_1', 'commande' => $uuid, 'montant' => $total, 'devise' => 'eur', 'statut' => 'expired',
        ]));

        self::assertSame('paid', $this->statut($commande));
        self::assertSame(4, $this->stock($produit));
        self::assertSame(['payment_gateway' => 'stripe', 'payment_reference' => 'pi_test_1'], $this->paiement($commande));
        self::assertSame($lectures, DoublureStripeApi::$lectures, 'Aucun appel à Stripe.');
        self::assertCount(1, DoublureStripeApi::$captures);
        self::assertSame([], DoublureStripeApi::$annulations);
    }

    #[Test]
    public function uneChargeAuMontantEtALaDeviseFalsifiesNEstPasCrueSurParole(): void
    {
        [$commande, $produit, $total] = $this->commande(stock: 5, quantite: 1);
        $uuid = $commande->getId()->toRfc4122();
        // Stripe (l'API) fait foi : le PaymentIntent vaut 1 centime, la charge utile affirme le total.
        DoublureStripeApi::autoriser('pi_test_1', $uuid, 1);
        $this->em()->clear();

        $this->traitement()->consume(new RemoteEvent('checkout.session.completed', 'evt_1', [
            'objet' => 'cs_test_a1', 'payment_intent' => 'pi_test_1', 'commande' => $uuid, 'montant' => $total, 'devise' => 'eur', 'statut' => 'complete',
        ]));

        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertSame([], DoublureStripeApi::$captures);
        self::assertSame([['id' => 'pi_test_1', 'cle' => 'cancel-pi_test_1']], DoublureStripeApi::$annulations);
    }
}
