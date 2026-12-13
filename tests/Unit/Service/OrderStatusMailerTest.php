<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\Langue;
use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\Enum\Transporteur;
use App\Payment\Remboursement;
use App\Service\EnvoyeurEmail;
use App\Service\OrderStatusMailer;
use App\Workflow\DonneesExpedition;
use App\Workflow\OrderContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(OrderStatusMailer::class)]
final class OrderStatusMailerTest extends TestCase
{
    private LocaleSwitcher $locale;

    protected function setUp(): void
    {
        $this->locale = new LocaleSwitcher('fr', []);
    }

    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
    }

    private function mailer(EnvoyeurEmail $envoyeur): OrderStatusMailer
    {
        $routeur = $this->createStub(UrlGeneratorInterface::class);
        $routeur->method('generate')->willReturn('/compte/commandes/x');
        $traducteur = $this->createStub(TranslatorInterface::class);
        $traducteur->method('trans')->willReturnCallback(static fn (string $cle): string => $cle);

        return new OrderStatusMailer($envoyeur, $routeur, 'http://localhost:8000/', $traducteur, $this->locale);
    }

    private function commande(Langue $langue = Langue::Francais): Order
    {
        return new Order((new User())->setEmail('cliente@exemple.test'), $langue);
    }

    #[Test]
    public function expeditionSansDonneesLeveUneLogicException(): void
    {
        $envoyeur = $this->createMock(EnvoyeurEmail::class);
        $envoyeur->expects(self::never())->method('envoyer');

        $this->expectException(\LogicException::class);
        $this->mailer($envoyeur)->expedition($this->commande());
    }

    #[Test]
    public function remboursementSansReferenceLeveUneLogicException(): void
    {
        $envoyeur = $this->createMock(EnvoyeurEmail::class);
        $envoyeur->expects(self::never())->method('envoyer');

        $this->expectException(\LogicException::class);
        $this->mailer($envoyeur)->remboursement($this->commande());
    }

    #[Test]
    public function annulationSansMotifLeveUneLogicException(): void
    {
        $envoyeur = $this->createMock(EnvoyeurEmail::class);
        $envoyeur->expects(self::never())->method('envoyer');

        $this->expectException(\LogicException::class);
        $this->mailer($envoyeur)->annulation($this->commande());
    }

    #[Test]
    public function annulationParLaClienteNeFaitRien(): void
    {
        $envoyeur = $this->createMock(EnvoyeurEmail::class);
        $envoyeur->expects(self::never())->method('envoyer');
        $order = $this->commande();
        $order->setMarking(OrderStatus::Cancelled, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Cliente]);

        $this->mailer($envoyeur)->annulation($order);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function expeditionEnvoieUnEmailVersLaClienteAvecLivraisonCinqJoursPlusTard(): void
    {
        Clock::set(new MockClock('2026-12-14 10:00:00 UTC'));
        $order = $this->commande();
        $order->setMarking(OrderStatus::Shipped, [OrderContext::EXPEDITION => new DonneesExpedition(Transporteur::Pianissimo, 'PN-AAAA-BBBB-CCCC')]);
        $recu = null;
        $envoyeur = $this->createMock(EnvoyeurEmail::class);
        $envoyeur->expects(self::once())->method('envoyer')->willReturnCallback(static function (TemplatedEmail $email) use (&$recu): void {
            $recu = $email;
        });

        $this->mailer($envoyeur)->expedition($order);

        self::assertInstanceOf(TemplatedEmail::class, $recu);
        self::assertSame('cliente@exemple.test', $recu->getTo()[0]->getAddress());
        self::assertSame('commande_expediee.sujet', $recu->getSubject());
        self::assertSame('emails/commande_expediee.html.twig', $recu->getHtmlTemplate());
        self::assertSame('http://localhost:8000/compte/commandes/x', $recu->getContext()['orderUrl'], 'Barre finale de DEFAULT_URI retirée.');
        $livraison = $recu->getContext()['livraisonEstimee'];
        self::assertInstanceOf(\DateTimeImmutable::class, $livraison);
        self::assertSame('2026-12-19', $livraison->format('Y-m-d'), 'Date d\'expédition + 5 jours.');
    }

    #[Test]
    public function remboursementPorteLeTotalDeLaCommande(): void
    {
        $order = $this->commande();
        $order->setMarking(OrderStatus::Refunded, [OrderContext::REMBOURSEMENT => new Remboursement('SIMU-RB-1', 0)]);
        $recu = null;
        $envoyeur = $this->createMock(EnvoyeurEmail::class);
        $envoyeur->expects(self::once())->method('envoyer')->willReturnCallback(static function (TemplatedEmail $email) use (&$recu): void {
            $recu = $email;
        });

        $this->mailer($envoyeur)->remboursement($order);

        self::assertSame($order->getTotalInCents(), $recu->getContext()['montantEnCentimes']);
        self::assertSame('emails/commande_remboursee.html.twig', $recu->getHtmlTemplate());
    }

    #[Test]
    public function lEnvoiSeFaitDansLaLangueDeLaCommandeEtLaLocaleEstRestauree(): void
    {
        $order = $this->commande(Langue::Japonais);
        $order->setMarking(OrderStatus::Cancelled, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Expiration]);
        $pendantEnvoi = null;
        $recu = null;
        $envoyeur = $this->createMock(EnvoyeurEmail::class);
        $envoyeur->expects(self::once())->method('envoyer')->willReturnCallback(function (TemplatedEmail $email) use (&$pendantEnvoi, &$recu): void {
            $pendantEnvoi = $this->locale->getLocale();
            $recu = $email;
        });

        $this->mailer($envoyeur)->annulation($order);

        self::assertSame('ja', $pendantEnvoi, 'Locale de la commande pendant l\'envoi.');
        self::assertSame('ja', $recu->getLocale());
        self::assertSame('fr', $this->locale->getLocale(), 'Locale du processus restaurée après l\'envoi.');
    }

    #[Test]
    public function laLocaleEstRestaureeMemeSiLEnvoiEchoue(): void
    {
        $order = $this->commande(Langue::Anglais);
        $order->setMarking(OrderStatus::Cancelled, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Administration]);
        $envoyeur = $this->createStub(EnvoyeurEmail::class);
        $envoyeur->method('envoyer')->willThrowException(new \RuntimeException('SMTP indisponible'));

        try {
            $this->mailer($envoyeur)->annulation($order);
            self::fail('L\'exception d\'envoi doit remonter au mailer (l\'abonné la journalise).');
        } catch (\RuntimeException) {
            self::assertSame('fr', $this->locale->getLocale(), 'Locale du processus restaurée malgré l\'échec.');
        }
    }
}
