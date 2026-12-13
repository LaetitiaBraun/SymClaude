<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Enum\Transporteur;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Workflow\DonneesExpedition;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Point technique de l'ADR 0012 § 2 : le contexte modifié pendant l'événement `transition` atteint le marking store.
 */
final class ContexteDeTransitionTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function leContexteCompleteParLEvenementTransitionAtteintSetMarking(): void
    {
        self::bootKernel();
        /** @var WorkflowInterface $workflow */
        $workflow = self::getContainer()->get('state_machine.order_process');

        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();

        // Aucun contexte d'expédition fourni : l'écouteur de `transition.ship` le complète.
        $workflow->apply($commande, OrderTransition::SHIP, [OrderContext::SANS_EFFETS => true]);

        self::assertSame(Transporteur::Pianissimo, $commande->getCarrier());
        self::assertMatchesRegularExpression('/^PN-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/', (string) $commande->getTrackingNumber());
        self::assertNotNull($commande->getShippedAt());
    }

    #[Test]
    public function unContexteDExpeditionFourniParLAppelantEstConserve(): void
    {
        self::bootKernel();
        /** @var WorkflowInterface $workflow */
        $workflow = self::getContainer()->get('state_machine.order_process');

        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();
        $workflow->apply($commande, OrderTransition::SHIP, [OrderContext::EXPEDITION => new DonneesExpedition(Transporteur::Pianissimo, 'PN-TEST-TEST-TEST')]);

        self::assertSame('PN-TEST-TEST-TEST', $commande->getTrackingNumber());
    }
}
