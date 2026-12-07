<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\PaymentOutcome;
use App\Exception\QuotaDemoDepasseException;
use App\Exception\StockInsuffisantException;
use App\Repository\OrderRepository;
use App\Service\OrderPaymentService;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrderPaymentService::class)]
final class OrderPaymentServiceTest extends TestCase
{
    /**
     * @param bool|null $annulation résultat de l'annulation ; null = commande introuvable
     */
    private function service(?bool $annulation): OrderPaymentService
    {
        $commande = new Order(new User());

        $transitioner = $this->createStub(OrderTransitioner::class);
        $transitioner->method('appliquer')->willReturnCallback(
            static function (Order $o, string $transition) use ($annulation): bool {
                if (OrderTransition::PAY === $transition) {
                    throw new StockInsuffisantException('Piano');
                }

                return (bool) $annulation;
            },
        );

        $depot = $this->createStub(OrderRepository::class);
        $depot->method('find')->willReturn(null === $annulation ? null : $commande);

        return new OrderPaymentService($transitioner, $depot, $this->createStub(ManagerRegistry::class));
    }

    #[Test]
    public function uneRuptureDeStockAnnuleeRenvoieOutOfStock(): void
    {
        self::assertSame(PaymentOutcome::OutOfStock, $this->service(true)->payer(new Order(new User())));
    }

    #[Test]
    public function unQuotaDeDemoDepasseRenvoieQuotaExceededSansAnnulerLaCommande(): void
    {
        $transitioner = $this->createMock(OrderTransitioner::class);
        $transitioner->expects(self::once())->method('appliquer')->willThrowException(new QuotaDemoDepasseException(3));
        $service = new OrderPaymentService($transitioner, $this->createStub(OrderRepository::class), $this->createStub(ManagerRegistry::class));

        self::assertSame(PaymentOutcome::QuotaExceeded, $service->payer(new Order(new User())));
    }

    #[Test]
    public function uneAnnulationNonAppliqueeRenvoieAlreadyProcessed(): void
    {
        self::assertSame(PaymentOutcome::AlreadyProcessed, $this->service(false)->payer(new Order(new User())));
    }

    #[Test]
    public function uneCommandeIntrouvableRenvoieAlreadyProcessed(): void
    {
        self::assertSame(PaymentOutcome::AlreadyProcessed, $this->service(null)->payer(new Order(new User())));
    }
}
