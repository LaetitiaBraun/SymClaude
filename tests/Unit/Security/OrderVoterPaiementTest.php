<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Security\Voter\OrderVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[CoversClass(OrderVoter::class)]
final class OrderVoterPaiementTest extends TestCase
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
        $commande->setMarking($statut);

        return $commande;
    }

    #[Test]
    public function laProprietairePeutPayerUneCommandeEnAttente(): void
    {
        $cliente = new User();

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            (new OrderVoter())->vote($this->jeton($cliente), $this->commande($cliente, OrderStatus::PendingPayment), [OrderVoter::PAY]),
            'La propriétaire doit pouvoir payer une commande en attente.',
        );
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonPayables(): iterable
    {
        foreach ([OrderStatus::Cart, OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Refunded] as $statut) {
            yield $statut->value => [$statut];
        }
    }

    #[Test]
    #[DataProvider('statutsNonPayables')]
    public function laProprietaireNePeutPasPayerHorsAttenteDePaiement(OrderStatus $statut): void
    {
        $cliente = new User();

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new OrderVoter())->vote($this->jeton($cliente), $this->commande($cliente, $statut), [OrderVoter::PAY]),
            'Seul l\'état « pending_payment » autorise le paiement.',
        );
    }

    #[Test]
    public function uneAutreClienteNePeutPasPayer(): void
    {
        $commande = $this->commande(new User(), OrderStatus::PendingPayment);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new OrderVoter())->vote($this->jeton(new User()), $commande, [OrderVoter::PAY]),
            'Une autre cliente ne peut pas payer.',
        );
    }

    #[Test]
    public function unAnonymeNePeutPasPayer(): void
    {
        $commande = $this->commande(new User(), OrderStatus::PendingPayment);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new OrderVoter())->vote($this->jeton(null), $commande, [OrderVoter::PAY]),
            'Un anonyme ne peut pas payer.',
        );
    }
}
