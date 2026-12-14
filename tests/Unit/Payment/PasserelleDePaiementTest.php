<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Entity\Order;
use App\Entity\User;
use App\Payment\Passerelle;
use App\Payment\PasserelleDePaiement;
use App\Payment\PaymentGatewayInterface;
use App\Payment\Remboursement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(PasserelleDePaiement::class)]
final class PasserelleDePaiementTest extends TestCase
{
    private function composite(Passerelle $active, string $urlRenvoyee = '/paiement/x'): PasserelleDePaiement
    {
        $simulee = $this->createStub(PaymentGatewayInterface::class);
        $simulee->method('startPayment')->willReturn($urlRenvoyee);
        $simulee->method('refund')->willReturn(new Remboursement('SIMU', 100));
        $stripe = $this->createStub(PaymentGatewayInterface::class);
        $stripe->method('startPayment')->willReturn($urlRenvoyee);
        $stripe->method('refund')->willReturn(new Remboursement('re_test', 100));

        return new PasserelleDePaiement(
            new ServiceLocator(['fake' => static fn () => $simulee, 'stripe' => static fn () => $stripe]),
            $active,
            ['checkout.stripe.com'],
        );
    }

    #[Test]
    #[DataProvider('urlsAutorisees')]
    public function uneRedirectionAutoriseeEstRenvoyeeTelleQuelle(string $url): void
    {
        self::assertSame($url, $this->composite(Passerelle::Stripe, $url)->startPayment(new Order(new User())));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlsAutorisees(): iterable
    {
        yield 'chemin relatif' => ['/paiement/0190a1b2-0000-7000-8000-000000000000'];
        yield 'chemin localisé' => ['/en/paiement/0190a1b2-0000-7000-8000-000000000000'];
        yield 'page Stripe' => ['https://checkout.stripe.com/c/pay/cs_test_a1B2c3#fidkdWxOYHwnPyd1blpxYHZxWjA0'];
        yield 'hôte en majuscules' => ['https://CHECKOUT.stripe.com/c/pay/cs_test_x'];
        yield 'port 443' => ['https://checkout.stripe.com:443/c/pay/cs_test_x'];
    }

    #[Test]
    #[DataProvider('urlsRefusees')]
    public function uneRedirectionNonAutoriseeLeveUneException(string $url): void
    {
        $this->expectException(\LogicException::class);

        $this->composite(Passerelle::Stripe, $url)->startPayment(new Order(new User()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlsRefusees(): iterable
    {
        yield 'vide' => [''];
        yield 'hôte implicite (//)' => ['//evil.example/paiement'];
        yield 'barre oblique inverse' => ['/\\evil.example'];
        yield 'barre oblique puis inverse au milieu' => ['/paiement\\..\\evil'];
        yield 'http' => ['http://checkout.stripe.com/c/pay/x'];
        yield 'hôte voisin' => ['https://checkout.stripe.com.evil.example/c/pay/x'];
        yield 'sous-domaine' => ['https://evil.checkout.stripe.com/c/pay/x'];
        yield 'hôte étranger' => ['https://evil.example/'];
        yield 'identifiants dans l\'URL' => ['https://checkout.stripe.com@evil.example/'];
        yield 'identifiants avant le bon hôte' => ['https://user:pass@checkout.stripe.com/'];
        yield 'port étranger' => ['https://checkout.stripe.com:8443/'];
        yield 'schéma javascript' => ['javascript:alert(1)'];
        yield 'sans schéma' => ['checkout.stripe.com/c/pay/x'];
        yield 'retour à la ligne' => ["/paiement\r\nLocation: https://evil.example"];
        yield 'espace' => ['https://checkout.stripe.com /x'];
    }

    #[Test]
    public function leMessageDeRefusNeContientPasLUrl(): void
    {
        try {
            $this->composite(Passerelle::Stripe, 'https://evil.example/?session=secret')->startPayment(new Order(new User()));
            self::fail('Une exception était attendue.');
        } catch (\LogicException $e) {
            self::assertStringNotContainsString('secret', $e->getMessage());
        }
    }

    #[Test]
    public function leRemboursementVaALaPasserelleQuiAEncaisseEtUneCommandeSansPasserelleEstSimulee(): void
    {
        $composite = $this->composite(Passerelle::Stripe);

        self::assertSame('SIMU', $composite->refund(new Order(new User()))->reference, 'Passerelle nulle : simulée, même si Stripe est actif.');
    }

    #[Test]
    public function leRemboursementVaAStripePourUneCommandeEncaisseeParStripeMemeSiLaSimulationEstActive(): void
    {
        $commande = new Order(new User());
        // Aucun setter (posé par le workflow au lot 2) : la propriété est fixée par réflexion.
        (new \ReflectionProperty(Order::class, 'paymentGateway'))->setValue($commande, Passerelle::Stripe);

        self::assertSame('re_test', $this->composite(Passerelle::Simulee)->refund($commande)->reference);
    }

    #[Test]
    public function lePaiementVaALaPasserelleActive(): void
    {
        $simulee = $this->createMock(PaymentGatewayInterface::class);
        $simulee->expects(self::never())->method('startPayment');
        $stripe = $this->createMock(PaymentGatewayInterface::class);
        $stripe->expects(self::once())->method('startPayment')->willReturn('https://checkout.stripe.com/c/pay/x');
        $composite = new PasserelleDePaiement(
            new ServiceLocator(['fake' => static fn () => $simulee, 'stripe' => static fn () => $stripe]),
            Passerelle::Stripe,
            ['checkout.stripe.com'],
        );

        $composite->startPayment(new Order(new User()));
    }
}
