<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Entity\Order;
use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Transitions autorisées et refusées du workflow `order_process` appliquées à de vraies commandes (ADR 0006).
 */
final class TransitionsOrderProcessTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /** Transitions qui mènent de `cart` à chaque état (chemins du graphe). */
    private const CHEMINS = [
        'cart' => [],
        'pending_payment' => [OrderTransition::CHECKOUT],
        'paid' => [OrderTransition::CHECKOUT, OrderTransition::PAY],
        'shipped' => [OrderTransition::CHECKOUT, OrderTransition::PAY, OrderTransition::SHIP],
        'cancelled' => [OrderTransition::CHECKOUT, OrderTransition::CANCEL],
        'refunded' => [OrderTransition::CHECKOUT, OrderTransition::PAY, OrderTransition::REFUND],
    ];

    /** Transitions autorisées depuis chaque état. */
    private const AUTORISEES = [
        'cart' => [OrderTransition::CHECKOUT],
        'pending_payment' => [OrderTransition::PAY, OrderTransition::CANCEL],
        'paid' => [OrderTransition::SHIP, OrderTransition::REFUND],
        'shipped' => [OrderTransition::REFUND],
        'cancelled' => [],
        'refunded' => [],
    ];

    private WorkflowInterface $workflow;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workflow = self::getContainer()->get('state_machine.order_process');
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    private function commandeAvecUneLigne(): Order
    {
        $commande = new Order(UserFactory::createOne());
        $commande->addItem(ProductFactory::createOne(['priceInCents' => 1_650_000, 'stock' => 3]), 1);

        return $commande;
    }

    /** `cancel` exige un motif dans le contexte (ADR 0012 § 4). */
    private function appliquer(Order $commande, string $transition): void
    {
        $this->workflow->apply($commande, $transition, OrderTransition::CANCEL === $transition ? [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Administration] : []);
    }

    private function commandeA(OrderStatus $etat): Order
    {
        $commande = $this->commandeAvecUneLigne();
        foreach (self::CHEMINS[$etat->value] as $transition) {
            $this->appliquer($commande, $transition);
        }
        self::assertSame($etat, $commande->getStatus(), 'Préparation : état de départ inattendu.');

        return $commande;
    }

    /**
     * @return iterable<string, array{OrderStatus, string}>
     */
    public static function transitionsInterdites(): iterable
    {
        $toutes = [OrderTransition::CHECKOUT, OrderTransition::PAY, OrderTransition::CANCEL, OrderTransition::SHIP, OrderTransition::REFUND];
        foreach (OrderStatus::cases() as $etat) {
            foreach (array_diff($toutes, self::AUTORISEES[$etat->value]) as $transition) {
                yield \sprintf('%s -> %s', $etat->value, $transition) => [$etat, $transition];
            }
        }
    }

    /**
     * @return iterable<string, array{OrderStatus, string, OrderStatus}>
     */
    public static function transitionsAutorisees(): iterable
    {
        yield 'checkout' => [OrderStatus::Cart, OrderTransition::CHECKOUT, OrderStatus::PendingPayment];
        yield 'pay' => [OrderStatus::PendingPayment, OrderTransition::PAY, OrderStatus::Paid];
        yield 'cancel' => [OrderStatus::PendingPayment, OrderTransition::CANCEL, OrderStatus::Cancelled];
        yield 'ship' => [OrderStatus::Paid, OrderTransition::SHIP, OrderStatus::Shipped];
        yield 'refund depuis paid' => [OrderStatus::Paid, OrderTransition::REFUND, OrderStatus::Refunded];
        yield 'refund depuis shipped' => [OrderStatus::Shipped, OrderTransition::REFUND, OrderStatus::Refunded];
    }

    #[Test]
    #[DataProvider('transitionsAutorisees')]
    public function uneTransitionAutoriseeMeneALEtatAttendu(OrderStatus $depart, string $transition, OrderStatus $arrivee): void
    {
        $commande = $this->commandeA($depart);

        self::assertTrue($this->workflow->can($commande, $transition), 'La transition devrait être possible.');
        $this->appliquer($commande, $transition);

        self::assertSame($arrivee, $commande->getStatus(), 'État d\'arrivée inattendu.');
    }

    #[Test]
    #[DataProvider('transitionsInterdites')]
    public function uneTransitionInterditeLeveUneExceptionEtLaisseLEtatIntact(OrderStatus $depart, string $transition): void
    {
        $commande = $this->commandeA($depart);

        self::assertFalse($this->workflow->can($commande, $transition), 'La transition devrait être refusée.');
        try {
            $this->appliquer($commande, $transition);
            self::fail('NotEnabledTransitionException attendue.');
        } catch (NotEnabledTransitionException) {
            self::assertSame($depart, $commande->getStatus(), 'Une transition refusée ne doit pas changer l\'état.');
        }
    }

    #[Test]
    public function leCheminCompletAboutitARemboursee(): void
    {
        $commande = $this->commandeAvecUneLigne();

        foreach ([OrderTransition::CHECKOUT, OrderTransition::PAY, OrderTransition::SHIP, OrderTransition::REFUND] as $transition) {
            $this->appliquer($commande, $transition);
        }

        self::assertSame(OrderStatus::Refunded, $commande->getStatus());
    }

    #[Test]
    public function checkoutEstRefuseSurUneCommandeSansLigne(): void
    {
        $commande = new Order(UserFactory::createOne());

        self::assertFalse($this->workflow->can($commande, OrderTransition::CHECKOUT), 'Une commande vide ne peut pas être validée.');
        $blocages = $this->workflow->buildTransitionBlockerList($commande, OrderTransition::CHECKOUT);
        self::assertFalse($blocages->isEmpty());
        self::assertSame('commande_vide', iterator_to_array($blocages)[0]->getCode(), 'Le blocage doit venir de la garde de commande vide.');

        $this->expectException(NotEnabledTransitionException::class);
        $this->workflow->apply($commande, OrderTransition::CHECKOUT);
    }

    #[Test]
    public function refundNEstPossibleQueDepuisPayeeEtExpediee(): void
    {
        $possibles = [];
        foreach (OrderStatus::cases() as $etat) {
            if ($this->workflow->can($this->commandeA($etat), OrderTransition::REFUND)) {
                $possibles[] = $etat->value;
            }
        }

        self::assertEqualsCanonicalizing(['paid', 'shipped'], $possibles, 'refund doit être limité à paid et shipped.');
    }

    #[Test]
    public function lEtatEstRelCommeUneEnumApresFlushEtClear(): void
    {
        $commande = $this->commandeA(OrderStatus::Paid);
        $this->em->persist($commande);
        $this->em->flush();
        $id = $commande->getId();
        $this->em->clear();

        $relue = $this->em->find(Order::class, $id);

        self::assertInstanceOf(Order::class, $relue);
        self::assertSame(OrderStatus::Paid, $relue->getStatus(), 'Le statut doit être relu comme un OrderStatus.');
        self::assertTrue($this->workflow->can($relue, OrderTransition::SHIP), 'Le workflow doit fonctionner sur la commande relue.');
    }

    #[Test]
    public function lEtatEnBaseEstLaValeurChaineDeLEnum(): void
    {
        $commande = $this->commandeA(OrderStatus::PendingPayment);
        $this->em->persist($commande);
        $this->em->flush();

        $brut = $this->em->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = ?', [$commande->getId()->toBinary()]);

        self::assertSame('pending_payment', $brut, 'La colonne doit contenir la valeur de l\'enum.');
    }
}
