<?php

declare(strict_types=1);

namespace App\Tests\Integration\Paiement;

use App\Entity\Order;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\Passerelle;
use App\Payment\PasserelleDePaiement;
use App\Payment\PaymentGatewayInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Colonnes `payment_gateway` et `payment_reference` (ADR 0013 § 6) et câblage de la passerelle composite.
 */
#[CoversClass(Order::class)]
#[CoversClass(PasserelleDePaiement::class)]
final class ColonnesPasserelleDeLaCommandeTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    #[Test]
    public function lAliasDeLaPasserelleEstLeComposite(): void
    {
        /** @var object $service */
        $service = self::getContainer()->get(PaymentGatewayInterface::class);
        self::assertInstanceOf(PasserelleDePaiement::class, $service);
    }

    #[Test]
    public function uneCommandeNonPayeeAPasserelleEtReferenceNulles(): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 3]), 1]])->enAttenteDePaiement()->create();

        $ligne = $this->em()->getConnection()->fetchAssociative('SELECT payment_gateway, payment_reference FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);

        self::assertSame(['payment_gateway' => null, 'payment_reference' => null], $ligne);
        self::assertNull($commande->getPaymentGateway());
        self::assertNull($commande->getPaymentReference());
    }

    #[Test]
    public function laPasserelleEstStockeeSousSaValeurEtLaReferenceEstUnique(): void
    {
        $premiere = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 3]), 1]])->enAttenteDePaiement()->create();
        $seconde = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 3]), 1]])->enAttenteDePaiement()->create();
        $connexion = $this->em()->getConnection();

        $connexion->executeStatement('UPDATE customer_order SET payment_gateway = :g, payment_reference = :r WHERE id = :id', ['g' => 'stripe', 'r' => 'pi_test_1', 'id' => $premiere->getId()->toBinary()]);
        $this->em()->clear();

        $rechargee = $this->em()->find(Order::class, $premiere->getId());
        self::assertSame(Passerelle::Stripe, $rechargee?->getPaymentGateway());
        self::assertSame('pi_test_1', $rechargee->getPaymentReference());

        $this->expectException(UniqueConstraintViolationException::class);
        $connexion->executeStatement('UPDATE customer_order SET payment_reference = :r WHERE id = :id', ['r' => 'pi_test_1', 'id' => $seconde->getId()->toBinary()]);
    }
}
