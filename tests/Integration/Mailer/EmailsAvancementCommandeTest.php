<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mailer;

use App\Entity\Order;
use App\Enum\Langue;
use App\Enum\MotifAnnulation;
use App\Enum\RefundOutcome;
use App\Enum\Transporteur;
use App\EventSubscriber\OrderStatusEmailSubscriber;
use App\Exception\RemboursementRefuseException;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\PaymentGatewayInterface;
use App\Payment\Remboursement;
use App\Service\EnvoyeurEmail;
use App\Service\OrderRefundService;
use App\Service\OrderStatusMailer;
use App\Tests\Functional\Paiement\DoublureStripeApi;
use App\Workflow\DonneesExpedition;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Emails d'expédition, de remboursement et d'annulation (ADR 0012 § 4), de bout en bout : transition par
 * `OrderTransitioner`, abonné `OrderStatusEmailSubscriber`, `OrderStatusMailer`, gabarits et traductions.
 */
#[CoversClass(OrderStatusMailer::class)]
#[CoversClass(OrderStatusEmailSubscriber::class)]
final class EmailsAvancementCommandeTest extends KernelTestCase
{
    use Factories;
    use MailerAssertionsTrait;
    use ResetDatabase;

    private const EMAIL_CLIENTE = 'cliente@exemple.test';

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function transitioner(): OrderTransitioner
    {
        return self::getContainer()->get(OrderTransitioner::class);
    }

    private function recharger(Order $commande): Order
    {
        $id = $commande->getId();
        $this->em()->clear();

        return $this->em()->find(Order::class, $id);
    }

    private function statut(Order $commande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    /**
     * Commande de 16 500,00 € dans la langue demandée, avec un piano nommé dans chaque langue.
     */
    private function commande(Langue $langue, string $etat): Order
    {
        $piano = ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'name' => 'Grand queue',
            'nameEn' => 'Concert grand',
            'nameJa' => 'コンサートグランド',
            'priceInCents' => 1_650_000,
            'stock' => 5,
        ]);
        $fabrique = OrderFactory::new(['locale' => $langue])->avecLignes([[$piano, 1]]);
        $fabrique = match ($etat) {
            'attente' => $fabrique->enAttenteDePaiement(),
            'payee' => $fabrique->payee(),
            'expediee' => $fabrique->expediee(),
            default => throw new \InvalidArgumentException($etat),
        };

        return $fabrique->create(['user' => UserFactory::createOne(['email' => self::EMAIL_CLIENTE])]);
    }

    private function courriel(int $rang = 0): TemplatedEmail
    {
        $courriel = self::getMailerMessage($rang);
        self::assertInstanceOf(TemplatedEmail::class, $courriel);

        return $courriel;
    }

    /**
     * @return iterable<string, array{Langue, string, string, string, string, string, string}>
     */
    public static function languesExpedition(): iterable
    {
        // langue, sujet, nom du piano, transporteur, date estimée (expédition du 14/12 + 5 jours), lien, montant
        yield 'fr' => [Langue::Francais, 'votre commande a été expédiée', 'Grand queue', 'Transports Pianissimo', '19 décembre 2026', 'http://localhost:8000/compte/commandes/', "16\u{202F}500,00\u{00A0}€"];
        yield 'en' => [Langue::Anglais, 'your order has been dispatched', 'Concert grand', 'Pianissimo Transport', '19 December 2026', 'http://localhost:8000/en/compte/commandes/', '€16,500.00'];
        yield 'ja' => [Langue::Japonais, 'ご注文を発送しました', 'コンサートグランド', 'ピアニッシモ運輸', '2026年12月19日', 'http://localhost:8000/ja/compte/commandes/', '€16,500.00'];
    }

    #[Test]
    #[DataProvider('languesExpedition')]
    public function lExpeditionEnvoieUnEmailCompletDansLaLangueDeLaCommande(Langue $langue, string $sujet, string $piano, string $transporteur, string $date, string $lien, string $montant): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();
        $conteneur->get('translator')->setLocale('fr');
        $commande = $this->commande($langue, 'payee');
        Clock::set(new MockClock('2026-12-14 10:00:00 UTC'));

        self::assertTrue($this->transitioner()->appliquer($this->recharger($commande), OrderTransition::SHIP));

        self::assertEmailCount(1);
        $courriel = $this->courriel();
        self::assertSame(self::EMAIL_CLIENTE, $courriel->getTo()[0]->getAddress(), 'Destinataire : la cliente.');
        self::assertStringContainsString($sujet, (string) $courriel->getSubject());
        $numero = (string) $this->em()->getConnection()->fetchOne('SELECT tracking_number FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
        self::assertNotSame('', $numero);
        foreach ([(string) $courriel->getHtmlBody(), (string) $courriel->getTextBody()] as $corps) {
            self::assertStringContainsString($piano, $corps, 'Ligne du snapshot dans la langue de la commande.');
            self::assertStringContainsString($transporteur, $corps, 'Transporteur traduit.');
            self::assertStringContainsString($numero, $corps, 'Numéro de suivi.');
            self::assertStringContainsString($date, $corps, 'Livraison estimée : expédition + 5 jours.');
            self::assertStringContainsString($montant, $corps, 'Montant au format de la langue.');
            self::assertStringContainsString($lien.$commande->getId()->toRfc4122(), $corps, 'Lien absolu localisé.');
        }
        self::assertSame('fr', $conteneur->get('translator')->getLocale(), 'La locale du processus est restaurée.');
    }

    /**
     * @return iterable<string, array{Langue, string, string, string}>
     */
    public static function languesRemboursement(): iterable
    {
        yield 'fr' => [Langue::Francais, 'votre commande a été remboursée', "16\u{202F}500,00\u{00A0}€", 'http://localhost:8000/compte/commandes/'];
        yield 'en' => [Langue::Anglais, 'your order has been refunded', '€16,500.00', 'http://localhost:8000/en/compte/commandes/'];
        yield 'ja' => [Langue::Japonais, 'ご注文を返金しました', '€16,500.00', 'http://localhost:8000/ja/compte/commandes/'];
    }

    #[Test]
    #[DataProvider('languesRemboursement')]
    public function leRemboursementEnvoieUnEmailAvecMontantEtReferenceDeLaPasserelle(Langue $langue, string $sujet, string $montant, string $lien): void
    {
        self::bootKernel();
        $commande = $this->commande($langue, 'payee');

        self::assertTrue($this->transitioner()->appliquer($this->recharger($commande), OrderTransition::REFUND));

        self::assertEmailCount(1);
        $courriel = $this->courriel();
        self::assertSame(self::EMAIL_CLIENTE, $courriel->getTo()[0]->getAddress());
        self::assertStringContainsString($sujet, (string) $courriel->getSubject());
        foreach ([(string) $courriel->getHtmlBody(), (string) $courriel->getTextBody()] as $corps) {
            self::assertStringContainsString($montant, $corps, 'Montant remboursé = total de la commande.');
            self::assertStringContainsString('SIMU-RB-'.$commande->getId()->toRfc4122(), $corps, 'Référence de remboursement de la passerelle.');
            self::assertStringContainsString($lien.$commande->getId()->toRfc4122(), $corps);
            self::assertStringContainsString(Langue::Francais === $langue ? 'Grand queue' : (Langue::Anglais === $langue ? 'Concert grand' : 'コンサートグランド'), $corps);
        }
    }

    #[Test]
    #[DataProvider('languesRemboursement')]
    public function leRemboursementSimuleNeMentionneNiStripeNiReferenceReEtAnnonceLaSimulation(Langue $langue, string $sujet, string $montant, string $lien): void
    {
        self::bootKernel();
        $commande = $this->commande($langue, 'payee');

        self::assertTrue($this->transitioner()->appliquer($this->recharger($commande), OrderTransition::REFUND));

        $courriel = $this->courriel();
        foreach ([(string) $courriel->getHtmlBody(), (string) $courriel->getTextBody()] as $corps) {
            self::assertStringNotContainsString('Stripe', $corps);
            self::assertDoesNotMatchRegularExpression('/\bre_/', $corps, 'Aucune référence de remboursement Stripe.');
            self::assertStringContainsString('SIMU-RB-', $corps);
        }
    }

    /**
     * @return iterable<string, array{Langue, string, string}>
     */
    public static function mentionsDeRemboursement(): iterable
    {
        yield 'fr' => [Langue::Francais, "Remboursement émis chez Stripe en mode test : aucun argent réel n'a été rendu.", 'Remboursement simulé'];
        yield 'en' => [Langue::Anglais, 'Refund issued through Stripe in test mode: no real money has moved.', 'Simulated refund'];
        yield 'ja' => [Langue::Japonais, 'Stripeのテストモードで返金を行いました。', '模擬の返金'];
    }

    #[Test]
    #[DataProvider('mentionsDeRemboursement')]
    public function leRemboursementStripeAnnonceLeModeTestEtNePretendPasEtreSimule(Langue $langue, string $mention, string $mentionSimulee): void
    {
        DoublureStripeApi::reinitialiser();
        self::bootKernel();
        $commande = $this->commande($langue, 'payee');
        $this->em()->getConnection()->executeStatement(
            "UPDATE customer_order SET payment_gateway = 'stripe', payment_reference = 'pi_test_1' WHERE id = :id",
            ['id' => $commande->getId()->toBinary()],
        );
        DoublureStripeApi::capture('pi_test_1', $commande->getId()->toRfc4122(), $commande->getTotalInCents());

        self::assertTrue($this->transitioner()->appliquer($this->recharger($commande), OrderTransition::REFUND));
        DoublureStripeApi::reinitialiser();

        $courriel = $this->courriel();
        foreach ([(string) $courriel->getHtmlBody(), (string) $courriel->getTextBody()] as $corps) {
            self::assertStringContainsString($mention, html_entity_decode($corps, \ENT_QUOTES | \ENT_HTML5));
            self::assertStringContainsString('re_test_0', $corps, 'Référence du remboursement Stripe.');
            self::assertStringNotContainsString($mentionSimulee, $corps);
        }
    }

    /**
     * @return iterable<string, array{Langue, MotifAnnulation, string, string}>
     */
    public static function motifsAnnulation(): iterable
    {
        yield 'fr administration' => [Langue::Francais, MotifAnnulation::Administration, 'votre commande a été annulée', 'annulation par la boutique'];
        yield 'fr rupture de stock' => [Langue::Francais, MotifAnnulation::RuptureDeStock, 'votre commande a été annulée', 'stock insuffisant au moment du paiement'];
        yield 'fr expiration' => [Langue::Francais, MotifAnnulation::Expiration, 'votre commande a été annulée', 'paiement non effectué dans le délai imparti'];
        yield 'en expiration' => [Langue::Anglais, MotifAnnulation::Expiration, 'your order has been cancelled', 'payment not made within the allotted time'];
        yield 'en administration' => [Langue::Anglais, MotifAnnulation::Administration, 'your order has been cancelled', 'cancelled by the shop'];
        yield 'ja rupture de stock' => [Langue::Japonais, MotifAnnulation::RuptureDeStock, 'ご注文をキャンセルしました', 'お支払い時点で在庫が不足していました'];
    }

    #[Test]
    #[DataProvider('motifsAnnulation')]
    public function lAnnulationEnvoieUnEmailAvecLeMotifTraduit(Langue $langue, MotifAnnulation $motif, string $sujet, string $motifTraduit): void
    {
        self::bootKernel();
        $commande = $this->commande($langue, 'attente');

        self::assertTrue($this->transitioner()->appliquer($this->recharger($commande), OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => $motif]));

        self::assertEmailCount(1);
        $courriel = $this->courriel();
        self::assertSame(self::EMAIL_CLIENTE, $courriel->getTo()[0]->getAddress());
        self::assertStringContainsString($sujet, (string) $courriel->getSubject());
        $prefixe = Langue::Francais === $langue ? '' : '/'.$langue->value;
        foreach ([(string) $courriel->getHtmlBody(), (string) $courriel->getTextBody()] as $corps) {
            self::assertStringContainsString($motifTraduit, $corps, 'Motif traduit.');
            self::assertStringContainsString('http://localhost:8000'.$prefixe.'/compte/commandes/'.$commande->getId()->toRfc4122(), $corps);
            self::assertStringContainsString(Langue::Francais === $langue ? "16\u{202F}500,00\u{00A0}€" : '€16,500.00', $corps, 'Total au format de la langue.');
        }
        self::assertSame('cancelled', $this->statut($commande));
    }

    #[Test]
    public function lAnnulationParLaClienteNEnvoieAucunEmail(): void
    {
        self::bootKernel();
        $commande = $this->commande(Langue::Francais, 'attente');

        self::assertTrue($this->transitioner()->appliquer($this->recharger($commande), OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Cliente]));

        self::assertEmailCount(0, message: 'La cliente voit la confirmation à l\'écran : aucun email.');
        self::assertSame('cancelled', $this->statut($commande));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function transitionsSansEffets(): iterable
    {
        yield 'expédition' => ['payee', OrderTransition::SHIP, []];
        yield 'remboursement' => ['payee', OrderTransition::REFUND, []];
        yield 'annulation' => ['attente', OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Administration]];
    }

    /**
     * @param array<string, mixed> $contexte
     */
    #[Test]
    #[DataProvider('transitionsSansEffets')]
    public function leContexteSansEffetsNEnvoieAucunEmail(string $etat, string $transition, array $contexte): void
    {
        self::bootKernel();
        $commande = $this->commande(Langue::Francais, $etat);
        $passerelle = $this->createMock(PaymentGatewayInterface::class);
        $passerelle->expects(self::never())->method('refund');
        self::getContainer()->set(PaymentGatewayInterface::class, $passerelle);
        /** @var WorkflowInterface $workflow */
        $workflow = self::getContainer()->get('state_machine.order_process');
        $contexteComplet = $contexte + [OrderContext::SANS_EFFETS => true];
        if (OrderTransition::SHIP === $transition) {
            $contexteComplet[OrderContext::EXPEDITION] = new DonneesExpedition(Transporteur::parDefaut(), 'PN-TEST-TEST-TEST');
        }
        if (OrderTransition::REFUND === $transition) {
            $contexteComplet[OrderContext::REMBOURSEMENT] = new Remboursement('DEMO-RB-X', 1);
        }

        $workflow->apply($this->recharger($commande), $transition, $contexteComplet);

        self::assertEmailCount(0, message: 'Le contexte « sans effets » ne doit envoyer aucun email.');
    }

    #[Test]
    public function unRefusDeLaPasserelleNEnvoieAucunEmailEtLaisseLaCommandePayee(): void
    {
        self::bootKernel();
        $passerelle = $this->createStub(PaymentGatewayInterface::class);
        $passerelle->method('refund')->willThrowException(new RemboursementRefuseException('Refus simulé.'));
        self::getContainer()->set(PaymentGatewayInterface::class, $passerelle);
        $commande = $this->commande(Langue::Francais, 'payee');

        $resultat = self::getContainer()->get(OrderRefundService::class)->rembourser($this->recharger($commande));

        self::assertSame(RefundOutcome::GatewayRefused, $resultat);
        self::assertEmailCount(0, message: 'Aucun email quand le remboursement est refusé.');
        self::assertSame('paid', $this->statut($commande));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function transitionsRepetees(): iterable
    {
        yield 'expédition' => ['payee', OrderTransition::SHIP, []];
        yield 'remboursement' => ['payee', OrderTransition::REFUND, []];
        yield 'annulation' => ['attente', OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Administration]];
    }

    /**
     * @param array<string, mixed> $contexte
     */
    #[Test]
    #[DataProvider('transitionsRepetees')]
    public function uneTransitionRepeteeNEnvoieQuUnSeulEmail(string $etat, string $transition, array $contexte): void
    {
        self::bootKernel();
        $commande = $this->commande(Langue::Francais, $etat);

        self::assertTrue($this->transitioner()->appliquer($this->recharger($commande), $transition, $contexte));
        self::assertFalse($this->transitioner()->appliquer($this->recharger($commande), $transition, $contexte), 'La seconde application est refusée.');

        self::assertEmailCount(1, message: 'Pas de doublon : un seul email malgré la transition répétée.');
    }

    #[Test]
    public function lePaiementEnvoieSeulementLEmailDeConfirmation(): void
    {
        self::bootKernel();
        $commande = $this->commande(Langue::Francais, 'attente');

        self::assertTrue($this->transitioner()->appliquer($this->recharger($commande), OrderTransition::PAY));

        self::assertEmailCount(1);
        self::assertStringContainsString('confirmation de votre commande', (string) $this->courriel()->getSubject(), 'Email de confirmation inchangé.');
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string}>
     */
    public static function echecsDEnvoi(): iterable
    {
        yield 'expédition' => ['payee', OrderTransition::SHIP, [], 'shipped'];
        yield 'remboursement' => ['payee', OrderTransition::REFUND, [], 'refunded'];
        yield 'annulation' => ['attente', OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Administration], 'cancelled'];
    }

    /**
     * @param array<string, mixed> $contexte
     */
    #[Test]
    #[DataProvider('echecsDEnvoi')]
    public function unEchecDEnvoiEstJournaliseSansAdresseEtLaTransitionEstAcquise(string $etat, string $transition, array $contexte, string $etatCible): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();
        $envoyeur = $this->createStub(EnvoyeurEmail::class);
        $envoyeur->method('envoyer')->willThrowException(new TransportException('Serveur SMTP indisponible'));
        $conteneur->set(EnvoyeurEmail::class, $envoyeur);
        $journal = new class extends AbstractLogger {
            /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
            public array $entrees = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->entrees[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
        $conteneur->set('logger', $journal);
        $commande = $this->commande(Langue::Francais, $etat);

        $appliquee = $this->transitioner()->appliquer($this->recharger($commande), $transition, $contexte);

        self::assertTrue($appliquee, 'La transition doit aboutir malgré l\'échec d\'envoi.');
        self::assertSame($etatCible, $this->statut($commande), 'La commande doit être dans l\'état cible.');
        $erreurs = array_values(array_filter($journal->entrees, static fn (array $e): bool => 'error' === $e['level']));
        self::assertCount(1, $erreurs, 'Une erreur journalisée.');
        self::assertIsString($erreurs[0]['context']['exception'], 'Seule la classe de l\'exception est journalisée (jamais son message).');
        self::assertStringNotContainsString(self::EMAIL_CLIENTE, $erreurs[0]['message'].json_encode($erreurs[0]['context'], \JSON_THROW_ON_ERROR), 'L\'adresse email ne doit pas être journalisée.');
        self::assertSame($commande->getId()->toRfc4122(), $erreurs[0]['context']['order'], 'La commande est identifiée par son UUID.');
    }

    #[Test]
    public function lEmailDExpeditionEstRenduSansContexteAvantLEnvoi(): void
    {
        self::bootKernel();
        $commande = $this->commande(Langue::Francais, 'payee');

        $this->transitioner()->appliquer($this->recharger($commande), OrderTransition::SHIP);

        $courriel = $this->courriel();
        self::assertTrue($courriel->isRendered());
        self::assertSame([], $courriel->getContext(), 'Corps rendu avant l\'envoi : aucun contexte (donc aucune entité).');
    }
}
