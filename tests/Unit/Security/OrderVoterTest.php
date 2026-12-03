<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Order;
use App\Entity\User;
use App\Security\Voter\OrderVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[CoversClass(OrderVoter::class)]
final class OrderVoterTest extends TestCase
{
    private function jeton(?User $utilisateur): TokenInterface
    {
        $jeton = $this->createStub(TokenInterface::class);
        $jeton->method('getUser')->willReturn($utilisateur);

        return $jeton;
    }

    #[Test]
    public function laProprietaireAccedeASaCommande(): void
    {
        $cliente = new User();
        $commande = new Order($cliente);

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            (new OrderVoter())->vote($this->jeton($cliente), $commande, [OrderVoter::VIEW]),
            'La propriétaire doit pouvoir voir sa commande.',
        );
    }

    #[Test]
    public function uneAutreClienteNAccedePasALaCommande(): void
    {
        $commande = new Order(new User());

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new OrderVoter())->vote($this->jeton(new User()), $commande, [OrderVoter::VIEW]),
            'Une autre cliente ne doit pas voir la commande.',
        );
    }

    #[Test]
    public function unVisiteurAnonymeNAccedePasALaCommande(): void
    {
        $commande = new Order(new User());

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new OrderVoter())->vote($this->jeton(null), $commande, [OrderVoter::VIEW]),
            'Un anonyme ne doit pas voir la commande.',
        );
    }

    #[Test]
    public function unAdministrateurNAccedePasALaCommandeDUnAutre(): void
    {
        $admin = (new User())->setRoles(['ROLE_ADMIN']);
        $commande = new Order(new User());

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new OrderVoter())->vote($this->jeton($admin), $commande, [OrderVoter::VIEW]),
            'Le rôle admin ne donne pas accès aux commandes d\'autrui par ce voter (back-office à part).',
        );
    }

    #[Test]
    public function leVoterSAbstientPourUnAutreAttribut(): void
    {
        $cliente = new User();

        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new OrderVoter())->vote($this->jeton($cliente), new Order($cliente), ['AUTRE_ATTRIBUT']),
            'Un attribut inconnu doit provoquer une abstention.',
        );
    }

    #[Test]
    public function leVoterSAbstientPourUnAutreSujet(): void
    {
        $cliente = new User();

        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new OrderVoter())->vote($this->jeton($cliente), new \stdClass(), [OrderVoter::VIEW]),
            'Un sujet qui n\'est pas une commande doit provoquer une abstention.',
        );
    }
}
