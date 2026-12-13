<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\Enum\Transporteur;
use App\Payment\Remboursement;
use App\Security\Voter\OrderVoter;
use App\Workflow\DonneesExpedition;
use App\Workflow\OrderContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[CoversClass(OrderVoter::class)]
final class OrderVoterAnnulationTest extends TestCase
{
    private function jeton(?User $utilisateur): TokenInterface
    {
        $jeton = $this->createStub(TokenInterface::class);
        $jeton->method('getUser')->willReturn($utilisateur);

        return $jeton;
    }

    private function commande(User $cliente, OrderStatus $statut): Order
    {
        $commande = new Order($cliente);
        $commande->setMarking($statut, [
            OrderContext::EXPEDITION => new DonneesExpedition(Transporteur::Pianissimo, 'PN-0000-0000-0000'),
            OrderContext::REMBOURSEMENT => new Remboursement('SIMU-RB-test', 0),
            OrderContext::MOTIF_ANNULATION => MotifAnnulation::Administration,
        ]);

        return $commande;
    }

    #[Test]
    public function laProprietairePeutAnnulerUneCommandeEnAttenteDePaiement(): void
    {
        $cliente = new User();

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            (new OrderVoter())->vote($this->jeton($cliente), $this->commande($cliente, OrderStatus::PendingPayment), [OrderVoter::CANCEL]),
            'La propriétaire doit pouvoir annuler une commande en attente de paiement.',
        );
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonAnnulables(): iterable
    {
        foreach ([OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Refunded] as $statut) {
            yield $statut->value => [$statut];
        }
    }

    #[Test]
    #[DataProvider('statutsNonAnnulables')]
    public function laProprietaireNePeutPasAnnulerHorsAttenteDePaiement(OrderStatus $statut): void
    {
        $cliente = new User();

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new OrderVoter())->vote($this->jeton($cliente), $this->commande($cliente, $statut), [OrderVoter::CANCEL]),
            \sprintf('L\'annulation par la cliente est refusée à l\'état « %s ».', $statut->value),
        );
    }

    #[Test]
    public function uneAutreClienteNePeutPasAnnuler(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new OrderVoter())->vote($this->jeton(new User()), $this->commande(new User(), OrderStatus::PendingPayment), [OrderVoter::CANCEL]),
            'Une autre cliente ne peut pas annuler.',
        );
    }

    #[Test]
    public function unAnonymeNePeutPasAnnuler(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new OrderVoter())->vote($this->jeton(null), $this->commande(new User(), OrderStatus::PendingPayment), [OrderVoter::CANCEL]),
            'Un anonyme ne peut pas annuler.',
        );
    }
}
