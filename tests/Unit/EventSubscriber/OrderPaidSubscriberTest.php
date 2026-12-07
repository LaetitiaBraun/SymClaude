<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\Order;
use App\Entity\User;
use App\EventSubscriber\OrderPaidSubscriber;
use App\Service\OrderConfirmationMailer;
use App\Service\QuotaDemoService;
use App\Workflow\OrderContext;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

#[CoversClass(OrderPaidSubscriber::class)]
final class OrderPaidSubscriberTest extends TestCase
{
    /**
     * @param array<string, mixed> $contexte
     */
    private function evenement(array $contexte = []): CompletedEvent
    {
        return new CompletedEvent(new Order(new User()), new Marking(), new Transition('pay', 'pending_payment', 'paid'), null, $contexte);
    }

    #[Test]
    public function unEchecDEnvoiDeLEmailEstJournaliseSansAnnulerLePaiement(): void
    {
        $mailer = $this->createMock(OrderConfirmationMailer::class);
        $mailer->expects(self::once())->method('send')->willThrowException(new \RuntimeException('SMTP indisponible'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $abonne = new OrderPaidSubscriber($this->createStub(Connection::class), $this->createStub(QuotaDemoService::class), $mailer, $logger);
        $abonne->envoyerLEmail($this->evenement());

        $this->addToAssertionCount(1); // aucune exception ne doit remonter
    }

    #[Test]
    public function leContexteSansEffetsNEnvoieAucunEmailEtNeToucheAucunStock(): void
    {
        $mailer = $this->createMock(OrderConfirmationMailer::class);
        $mailer->expects(self::never())->method('send');
        $connexion = $this->createMock(Connection::class);
        $connexion->expects(self::never())->method('executeStatement');

        $abonne = new OrderPaidSubscriber($connexion, $this->createStub(QuotaDemoService::class), $mailer, $this->createStub(LoggerInterface::class));
        $evenement = $this->evenement([OrderContext::SANS_EFFETS => true]);
        $abonne->decrementerLeStock($evenement);
        $abonne->envoyerLEmail($evenement);

        $this->addToAssertionCount(1);
    }
}
