<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Enum\OrderStatus;
use App\Workflow\OrderTransition;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Debug\TraceableWorkflow;
use Symfony\Component\Workflow\StateMachine;

/**
 * La configuration YAML (`config/packages/workflow.yaml`) est la spécification du graphe (ADR 0006 § 1).
 */
final class DefinitionOrderProcessTest extends KernelTestCase
{
    private function machine(): StateMachine
    {
        self::bootKernel();
        /** @var object $machine */
        $machine = self::getContainer()->get('state_machine.order_process');
        // En environnement de test (debug), le workflow est enveloppé par TraceableWorkflow : on retrouve l'instance réelle.
        if ($machine instanceof TraceableWorkflow) {
            $machine = (new \ReflectionProperty(TraceableWorkflow::class, 'workflow'))->getValue($machine);
        }
        self::assertInstanceOf(StateMachine::class, $machine, 'order_process doit être une state_machine, pas un workflow.');

        return $machine;
    }

    /**
     * @param iterable<mixed> $places
     *
     * @return list<string>
     */
    private static function valeurs(iterable $places): array
    {
        $valeurs = [];
        foreach ($places as $place) {
            $valeurs[] = $place instanceof \BackedEnum ? (string) $place->value : (string) $place;
        }

        return $valeurs;
    }

    #[Test]
    public function lesPlacesSontExactementLesValeursDeLEnum(): void
    {
        $places = self::valeurs(array_keys($this->machine()->getDefinition()->getPlaces()));
        $attendues = array_map(static fn (OrderStatus $e): string => $e->value, OrderStatus::cases());

        self::assertEqualsCanonicalizing($attendues, $places, 'Les places doivent être égales aux valeurs de OrderStatus.');
    }

    #[Test]
    public function lEtatInitialEstCart(): void
    {
        $initiales = self::valeurs($this->machine()->getDefinition()->getInitialPlaces());

        self::assertSame([OrderStatus::Cart->value], $initiales, "L'état initial doit être « cart ».");
    }

    #[Test]
    public function lesCinqTransitionsOntLesBonsDepartsEtArrivees(): void
    {
        $attendu = [
            OrderTransition::CHECKOUT => [[OrderStatus::Cart], OrderStatus::PendingPayment],
            OrderTransition::PAY => [[OrderStatus::PendingPayment], OrderStatus::Paid],
            OrderTransition::CANCEL => [[OrderStatus::PendingPayment], OrderStatus::Cancelled],
            OrderTransition::SHIP => [[OrderStatus::Paid], OrderStatus::Shipped],
            OrderTransition::REFUND => [[OrderStatus::Paid, OrderStatus::Shipped], OrderStatus::Refunded],
        ];

        $departs = [];
        $arrivees = [];
        foreach ($this->machine()->getDefinition()->getTransitions() as $transition) {
            $departs[$transition->getName()] = [...($departs[$transition->getName()] ?? []), ...self::valeurs($transition->getFroms())];
            $arrivees[$transition->getName()] = [...($arrivees[$transition->getName()] ?? []), ...self::valeurs($transition->getTos())];
        }

        self::assertEqualsCanonicalizing(array_keys($attendu), array_keys($departs), 'Les cinq transitions attendues, ni plus ni moins.');
        foreach ($attendu as $nom => [$froms, $to]) {
            self::assertEqualsCanonicalizing(
                array_map(static fn (OrderStatus $e): string => $e->value, $froms),
                $departs[$nom],
                \sprintf('Départs de « %s ».', $nom),
            );
            self::assertSame([$to->value], array_values(array_unique($arrivees[$nom])), \sprintf('Arrivée de « %s ».', $nom));
        }
    }

    #[Test]
    public function lesConstantesDeTransitionCorrespondentAuxNomsConfigures(): void
    {
        $noms = [];
        foreach ($this->machine()->getDefinition()->getTransitions() as $transition) {
            $noms[$transition->getName()] = true;
        }
        $constantes = array_values((new \ReflectionClass(OrderTransition::class))->getConstants());

        self::assertEqualsCanonicalizing($constantes, array_keys($noms), 'OrderTransition doit lister exactement les transitions du workflow.');
    }
}
