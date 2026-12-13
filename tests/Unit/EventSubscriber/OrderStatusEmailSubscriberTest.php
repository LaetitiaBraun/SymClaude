<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\EventSubscriber\OrderStatusEmailSubscriber;
use App\Service\OrderStatusMailer;
use App\Workflow\OrderContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

#[CoversClass(OrderStatusEmailSubscriber::class)]
final class OrderStatusEmailSubscriberTest extends TestCase
{
    /**
     * @param array<string, mixed> $contexte
     */
    private function evenement(Order $order, string $transition, array $contexte = []): CompletedEvent
    {
        return new CompletedEvent($order, new Marking(), new Transition($transition, 'a', 'b'), null, $contexte);
    }

    private function commandeAnnulee(MotifAnnulation $motif): Order
    {
        $order = new Order(new User());
        $order->setMarking(OrderStatus::Cancelled, [OrderContext::MOTIF_ANNULATION => $motif]);

        return $order;
    }

    #[Test]
    public function apresExpeditionLEmailDExpeditionEstEnvoye(): void
    {
        $mailer = $this->createMock(OrderStatusMailer::class);
        $order = new Order(new User());
        $mailer->expects(self::once())->method('expedition')->with($order);
        $mailer->expects(self::never())->method('remboursement');
        $mailer->expects(self::never())->method('annulation');

        (new OrderStatusEmailSubscriber($mailer, $this->createStub(LoggerInterface::class)))->apresExpedition($this->evenement($order, 'ship'));
    }

    #[Test]
    public function apresRemboursementLEmailDeRemboursementEstEnvoye(): void
    {
        $mailer = $this->createMock(OrderStatusMailer::class);
        $order = new Order(new User());
        $mailer->expects(self::once())->method('remboursement')->with($order);
        $mailer->expects(self::never())->method('expedition');
        $mailer->expects(self::never())->method('annulation');

        (new OrderStatusEmailSubscriber($mailer, $this->createStub(LoggerInterface::class)))->apresRemboursement($this->evenement($order, 'refund'));
    }

    #[Test]
    public function apresAnnulationParLAdministrationLEmailDAnnulationEstEnvoye(): void
    {
        $mailer = $this->createMock(OrderStatusMailer::class);
        $order = $this->commandeAnnulee(MotifAnnulation::Administration);
        $mailer->expects(self::once())->method('annulation')->with($order);

        (new OrderStatusEmailSubscriber($mailer, $this->createStub(LoggerInterface::class)))->apresAnnulation($this->evenement($order, 'cancel'));
    }

    #[Test]
    public function apresAnnulationParLaClienteAucunEmailNEstEnvoye(): void
    {
        $mailer = $this->createMock(OrderStatusMailer::class);
        $mailer->expects(self::never())->method('annulation');

        (new OrderStatusEmailSubscriber($mailer, $this->createStub(LoggerInterface::class)))
            ->apresAnnulation($this->evenement($this->commandeAnnulee(MotifAnnulation::Cliente), 'cancel'));
    }

    #[Test]
    public function leContexteSansEffetsNEnvoieAucunEmail(): void
    {
        $mailer = $this->createMock(OrderStatusMailer::class);
        $mailer->expects(self::never())->method('expedition');
        $mailer->expects(self::never())->method('remboursement');
        $mailer->expects(self::never())->method('annulation');
        $abonne = new OrderStatusEmailSubscriber($mailer, $this->createStub(LoggerInterface::class));
        $contexte = [OrderContext::SANS_EFFETS => true];

        $abonne->apresExpedition($this->evenement(new Order(new User()), 'ship', $contexte));
        $abonne->apresRemboursement($this->evenement(new Order(new User()), 'refund', $contexte));
        $abonne->apresAnnulation($this->evenement($this->commandeAnnulee(MotifAnnulation::Administration), 'cancel', $contexte));

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function unSujetQuiNEstPasUneCommandeEstIgnore(): void
    {
        $mailer = $this->createMock(OrderStatusMailer::class);
        $mailer->expects(self::never())->method('expedition');
        $evenement = new CompletedEvent(new \stdClass(), new Marking(), new Transition('ship', 'a', 'b'));

        (new OrderStatusEmailSubscriber($mailer, $this->createStub(LoggerInterface::class)))->apresExpedition($evenement);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function unEchecDEnvoiEstJournaliseSansAdresseEtNeRemontePas(): void
    {
        $mailer = $this->createStub(OrderStatusMailer::class);
        $mailer->method('expedition')->willThrowException(new \RuntimeException('SMTP indisponible'));
        $mailer->method('remboursement')->willThrowException(new \RuntimeException('SMTP indisponible'));
        $mailer->method('annulation')->willThrowException(new \RuntimeException('SMTP indisponible'));
        $user = (new User())->setEmail('cliente@exemple.test');
        $order = new Order($user);
        $order->setMarking(OrderStatus::Cancelled, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Expiration]);
        $contextes = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(3))->method('error')->willReturnCallback(static function (string $message, array $contexte) use (&$contextes): void {
            $contextes[] = [$message, $contexte];
        });
        $abonne = new OrderStatusEmailSubscriber($mailer, $logger);

        $abonne->apresExpedition($this->evenement($order, 'ship'));
        $abonne->apresRemboursement($this->evenement($order, 'refund'));
        $abonne->apresAnnulation($this->evenement($order, 'cancel'));

        self::assertCount(3, $contextes);
        foreach ($contextes as [$message, $contexte]) {
            self::assertSame($order->getId()->toRfc4122(), $contexte['order']);
            self::assertStringNotContainsString('cliente@exemple.test', $message.json_encode([$contexte['nature'], $contexte['order']], \JSON_THROW_ON_ERROR), 'Aucune adresse email dans le journal.');
        }
        self::assertSame(['expédition', 'remboursement', 'annulation'], array_map(static fn (array $c): string => $c[1]['nature'], $contextes));
    }

    #[Test]
    public function lesEcouteursSontEnregistresEnDernierSurLesTroisTransitions(): void
    {
        $attendus = ['apresExpedition' => 'ship', 'apresRemboursement' => 'refund', 'apresAnnulation' => 'cancel'];
        foreach ($attendus as $methode => $transition) {
            $attributs = (new \ReflectionMethod(OrderStatusEmailSubscriber::class, $methode))->getAttributes(AsEventListener::class);
            self::assertCount(1, $attributs);
            $arguments = $attributs[0]->getArguments();
            self::assertSame('workflow.order_process.completed.'.$transition, $arguments['event']);
            self::assertSame(-10, $arguments['priority'], 'Priorité −10 : après la remise en stock.');
        }
    }
}
