<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Entity\Order;
use App\Enum\MotifAnnulation;
use App\Enum\Transporteur;
use App\Expedition\GenerateurNumeroSuivi;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Payment\PaymentGatewayInterface;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Expédition simulée, annulation avec motif et contexte `SANS_EFFETS` (ADR 0012 § 2 à 4), sur `app_test`.
 */
final class ExpeditionEtAnnulationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function recharger(Order $commande): Order
    {
        $id = $commande->getId();
        $this->em()->clear();

        return $this->em()->find(Order::class, $id);
    }

    /**
     * @return array<string, mixed>
     */
    private function ligne(Order $commande): array
    {
        return $this->em()->getConnection()->fetchAssociative('SELECT * FROM customer_order WHERE id = :id', ['id' => $commande->getId()->toBinary()]) ?: [];
    }

    private function payee(): Order
    {
        return OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();
    }

    #[Test]
    public function expedierPoseTransporteurNumeroEtDateEnBase(): void
    {
        self::bootKernel();
        $commande = $this->payee();

        $appliquee = self::getContainer()->get(OrderTransitioner::class)->appliquer($this->recharger($commande), OrderTransition::SHIP);

        self::assertTrue($appliquee);
        $ligne = $this->ligne($commande);
        self::assertSame('shipped', $ligne['status']);
        self::assertSame(Transporteur::Pianissimo->value, $ligne['carrier']);
        self::assertMatchesRegularExpression('/^PN-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/', (string) $ligne['tracking_number']);
        self::assertNotNull($ligne['shipped_at']);
    }

    #[Test]
    public function leNumeroVientDuGenerateurDuConteneur(): void
    {
        self::bootKernel();
        $generateur = $this->createStub(GenerateurNumeroSuivi::class);
        $generateur->method('generer')->willReturn('PN-TEST-TEST-TEST');
        self::getContainer()->set(GenerateurNumeroSuivi::class, $generateur);
        $commande = $this->payee();

        self::getContainer()->get(OrderTransitioner::class)->appliquer($this->recharger($commande), OrderTransition::SHIP);

        self::assertSame('PN-TEST-TEST-TEST', $this->ligne($commande)['tracking_number']);
    }

    #[Test]
    public function deuxCommandesNePeuventPasPartagerLeMemeNumeroDeSuivi(): void
    {
        self::bootKernel();
        $premiere = OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]])->expediee()->create();
        $seconde = OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]])->expediee()->create();
        $numero = (string) $this->ligne($premiere)['tracking_number'];

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em()->getConnection()->executeStatement('UPDATE customer_order SET tracking_number = :n WHERE id = :id', ['n' => $numero, 'id' => $seconde->getId()->toBinary()]);
    }

    #[Test]
    public function plusieursCommandesSansNumeroCohabitent(): void
    {
        self::bootKernel();
        OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]])->payee()->create();
        OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]])->payee()->create();

        self::assertSame(2, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM customer_order WHERE tracking_number IS NULL'));
    }

    #[Test]
    public function annulerSansMotifLeveUneLogicException(): void
    {
        self::bootKernel();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]])->enAttenteDePaiement()->create();

        $this->expectException(\LogicException::class);
        self::getContainer()->get(OrderTransitioner::class)->appliquer($this->recharger($commande), OrderTransition::CANCEL);
    }

    #[Test]
    public function annulerAvecUnMotifLEnregistreAvecLaDate(): void
    {
        self::bootKernel();
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]])->enAttenteDePaiement()->create();

        self::getContainer()->get(OrderTransitioner::class)->appliquer($this->recharger($commande), OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Expiration]);

        $ligne = $this->ligne($commande);
        self::assertSame('cancelled', $ligne['status']);
        self::assertSame('expiration', $ligne['cancellation_reason']);
        self::assertNotNull($ligne['cancelled_at']);
    }

    #[Test]
    public function lesFabriquesPosentLeMotifEtUnNumeroDeterministe(): void
    {
        self::bootKernel();
        $annulee = OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]])->annulee(MotifAnnulation::Cliente)->create();
        $expediee = OrderFactory::new()->avecLignes([[ProductFactory::createOne(), 1]])->expediee()->create();

        self::assertSame('cliente', $this->ligne($annulee)['cancellation_reason']);
        self::assertSame(Transporteur::Pianissimo, $expediee->getCarrier());
        self::assertNotNull($expediee->getTrackingNumber());
    }

    #[Test]
    public function sansEffetsLaPasserelleNEstPasAppeleeEtLaReferenceEstDeDemo(): void
    {
        self::bootKernel();
        $passerelle = $this->createMock(PaymentGatewayInterface::class);
        $passerelle->expects(self::never())->method('refund');
        self::getContainer()->set(PaymentGatewayInterface::class, $passerelle);
        /** @var WorkflowInterface $workflow */
        $workflow = self::getContainer()->get('state_machine.order_process');
        $commande = $this->payee();

        $workflow->apply($commande, OrderTransition::REFUND, [OrderContext::SANS_EFFETS => true]);

        self::assertSame('DEMO-RB-'.$commande->getId()->toRfc4122(), $commande->getRefundReference());
        self::assertNotNull($commande->getRefundedAt());
    }

    #[Test]
    public function sansEffetsLesDonneesDExpeditionSontPoseesEtAucunEmailNEstEnvoye(): void
    {
        self::bootKernel();
        /** @var WorkflowInterface $workflow */
        $workflow = self::getContainer()->get('state_machine.order_process');
        $commande = $this->payee();

        $workflow->apply($commande, OrderTransition::SHIP, [OrderContext::SANS_EFFETS => true]);

        self::assertNotNull($commande->getTrackingNumber());
        self::assertNotNull($commande->getShippedAt());
        self::assertEmailCount(0);
    }
}
