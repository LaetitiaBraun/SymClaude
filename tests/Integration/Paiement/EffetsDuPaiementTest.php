<?php

declare(strict_types=1);

namespace App\Tests\Integration\Paiement;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\Enum\PaymentOutcome;
use App\EventSubscriber\OrderPaidSubscriber;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Service\OrderPaymentService;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Effets métier du paiement au niveau service (stock, concurrence entre commandes), sur `app_test`.
 */
#[CoversClass(OrderPaidSubscriber::class)]
#[CoversClass(OrderPaymentService::class)]
#[CoversClass(OrderTransitioner::class)]
final class EffetsDuPaiementTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT stock FROM product WHERE id = :id', ['id' => $produit->getId()->toBinary()]);
    }

    private function statut(Order $commande): string
    {
        return (string) $this->em()->getConnection()->fetchOne('SELECT status FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
    }

    private function recharger(Order $commande): Order
    {
        $id = $commande->getId();
        $this->em()->clear();

        return $this->em()->find(Order::class, $id);
    }

    #[Test]
    public function unStockExactementEgalALaQuantiteCommandeeEstEpuiseSansErreur(): void
    {
        $produit = ProductFactory::createOne(['stock' => 3]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 3]])->enAttenteDePaiement()->create();

        $resultat = self::getContainer()->get(OrderPaymentService::class)->payer($this->recharger($commande));

        self::assertSame(PaymentOutcome::Paid, $resultat, 'Le paiement doit aboutir quand le stock couvre exactement la quantité.');
        self::assertSame(0, $this->stock($produit), 'Le stock doit tomber à zéro, jamais en dessous.');
        self::assertSame('paid', $this->statut($commande));
    }

    #[Test]
    public function deuxCommandesPourLaDerniereUniteNeVendentQuUneFois(): void
    {
        $produit = ProductFactory::createOne(['stock' => 1]);
        $premiere = OrderFactory::new()->avecLignes([[$produit, 1]])->enAttenteDePaiement()->create();
        $seconde = OrderFactory::new()->avecLignes([[$produit, 1]])->enAttenteDePaiement()->create();

        $service = self::getContainer()->get(OrderPaymentService::class);
        $resultat1 = $service->payer($this->recharger($premiere));
        $resultat2 = $service->payer($this->recharger($seconde));

        self::assertSame(PaymentOutcome::Paid, $resultat1, 'La première commande payée doit aboutir.');
        self::assertSame(PaymentOutcome::OutOfStock, $resultat2, 'La seconde doit être refusée pour rupture de stock.');
        self::assertSame(0, $this->stock($produit), 'Aucune survente : le stock ne doit pas devenir négatif.');
        self::assertSame('paid', $this->statut($premiere));
        self::assertSame('cancelled', $this->statut($seconde), 'La seconde commande doit être annulée.');
    }

    #[Test]
    public function unSecondPaiementSequentielNeDecrementePasDeuxFois(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 4]])->enAttenteDePaiement()->create();
        $service = self::getContainer()->get(OrderPaymentService::class);

        $premier = $service->payer($this->recharger($commande));
        $second = $service->payer($this->recharger($commande));

        self::assertSame(PaymentOutcome::Paid, $premier);
        self::assertSame(PaymentOutcome::AlreadyProcessed, $second, 'Le second paiement doit être signalé comme déjà traité.');
        self::assertSame(6, $this->stock($produit), 'Le stock ne doit être décrémenté qu\'une fois.');
    }

    #[Test]
    public function unePartieDesLignesEnRuptureAnnuleToutSansDecrementPartielNiPerteDeLaCommande(): void
    {
        $abondant = ProductFactory::createOne(['stock' => 10]);
        $rare = ProductFactory::createOne(['stock' => 1]);
        $commande = OrderFactory::new()->avecLignes([[$abondant, 2], [$rare, 2]])->enAttenteDePaiement()->create();

        $resultat = self::getContainer()->get(OrderPaymentService::class)->payer($this->recharger($commande));

        self::assertSame(PaymentOutcome::OutOfStock, $resultat);
        self::assertSame(10, $this->stock($abondant), 'Le stock de la ligne honorable doit rester intact (rollback).');
        self::assertSame(1, $this->stock($rare));
        self::assertSame('cancelled', $this->statut($commande));
    }

    #[Test]
    public function uneTransitionInterditeRenvoieFauxSansToucherALEtatNiAuStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->enAttenteDePaiement()->create();
        $transitioner = self::getContainer()->get(OrderTransitioner::class);

        // `ship` est interdit depuis pending_payment.
        $appliquee = $transitioner->appliquer($this->recharger($commande), OrderTransition::SHIP);

        self::assertFalse($appliquee, 'Une transition interdite doit renvoyer false.');
        self::assertSame(OrderStatus::PendingPayment->value, $this->statut($commande), 'L\'état ne doit pas changer.');
        self::assertSame(5, $this->stock($produit));
    }

    #[Test]
    public function lAnnulationNeRemetPasEnStockUneCommandeNonPayee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 2]])->enAttenteDePaiement()->create();

        $appliquee = self::getContainer()->get(OrderTransitioner::class)->appliquer($this->recharger($commande), OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Administration]);

        self::assertTrue($appliquee);
        self::assertSame(5, $this->stock($produit), 'Annuler avant paiement ne doit ni décrémenter ni incrémenter le stock.');
    }

    #[Test]
    public function uneRuptureDeStockAuPaiementEnregistreLeMotifRuptureDeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 0]);
        $commande = OrderFactory::new()->avecLignes([[$produit, 1]])->enAttenteDePaiement()->create();

        $resultat = self::getContainer()->get(OrderPaymentService::class)->payer($this->recharger($commande));

        self::assertSame(PaymentOutcome::OutOfStock, $resultat);
        $ligne = $this->em()->getConnection()->fetchAssociative('SELECT status, cancellation_reason, cancelled_at FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]);
        self::assertSame('cancelled', $ligne['status']);
        self::assertSame('rupture_de_stock', $ligne['cancellation_reason'], 'Le motif doit être la rupture de stock.');
        self::assertNotNull($ligne['cancelled_at']);
    }
}
