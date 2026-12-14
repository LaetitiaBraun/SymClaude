<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment\Stripe;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Exception\PaiementIndisponibleException;
use App\Exception\StripeApiException;
use App\Payment\Stripe\ParametresCheckout;
use App\Payment\Stripe\SessionCheckout;
use App\Payment\Stripe\StripeApi;
use App\Payment\Stripe\StripePaymentGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(StripePaymentGateway::class)]
final class StripePaymentGatewayTest extends TestCase
{
    private function commande(): Order
    {
        $commande = new Order(new User());
        $commande->addItem((new Product())->setName('Piano')->setPriceInCents(1_000_000), 1);

        return $commande;
    }

    private function parametres(): ParametresCheckout
    {
        $generateur = $this->createStub(UrlGeneratorInterface::class);
        $generateur->method('generate')->willReturn('/commande/x');

        return new ParametresCheckout($generateur, new MockClock('2026-12-14 12:00:00'), 'https://demo.example');
    }

    #[Test]
    public function lUrlRenvoyeeEstCelleDeLaSessionCheckoutEtLaCleDIdempotenceEstUniqueParAppel(): void
    {
        $api = $this->createMock(StripeApi::class);
        $commande = $this->commande();
        $cles = [];
        $api->expects(self::exactly(2))->method('creerSessionCheckout')->willReturnCallback(
            static function (array $parametres, string $cle) use (&$cles): SessionCheckout {
                $cles[] = $cle;

                return new SessionCheckout('cs_test_1', 'https://checkout.stripe.com/c/pay/cs_test_1');
            },
        );
        $passerelle = new StripePaymentGateway($api, $this->parametres(), $this->createStub(LoggerInterface::class));

        self::assertSame('https://checkout.stripe.com/c/pay/cs_test_1', $passerelle->startPayment($commande));
        $passerelle->startPayment($commande);

        self::assertNotSame($cles[0], $cles[1], 'Une session par clic : une clé par appel.');
        self::assertStringStartsWith('checkout-'.$commande->getId()->toRfc4122().'-', $cles[0]);
    }

    #[Test]
    public function unEchecDeStripeDevientUnePaiementIndisponibleSansDetailNiDonneeDeLaCliente(): void
    {
        $api = $this->createStub(StripeApi::class);
        $api->method('creerSessionCheckout')->willThrowException(new StripeApiException(503));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            self::anything(),
            self::callback(static fn (array $contexte): bool => 503 === $contexte['statut_http'] && StripeApiException::class === $contexte['exception'] && !isset($contexte['email'])),
        );
        $passerelle = new StripePaymentGateway($api, $this->parametres(), $logger);

        $this->expectException(PaiementIndisponibleException::class);

        $passerelle->startPayment($this->commande());
    }

    #[Test]
    public function unMontantHorsPlafondNAppelleJamaisStripe(): void
    {
        $api = $this->createMock(StripeApi::class);
        $api->expects(self::never())->method('creerSessionCheckout');
        $commande = new Order(new User());
        $commande->addItem((new Product())->setName('Piano')->setPriceInCents(100_000_000), 1);
        $passerelle = new StripePaymentGateway($api, $this->parametres(), $this->createStub(LoggerInterface::class));

        $this->expectException(PaiementIndisponibleException::class);

        $passerelle->startPayment($commande);
    }

    #[Test]
    public function uneCleLiveEstRefuseeAvantToutAppelReseau(): void
    {
        $appels = 0;
        $client = new MockHttpClient(static function () use (&$appels) {
            ++$appels;

            return new \Symfony\Component\HttpClient\Response\MockResponse('{}');
        });
        $passerelle = new StripePaymentGateway(new StripeApi($client, 'sk_live_secret'), $this->parametres(), $this->createStub(LoggerInterface::class));

        try {
            $passerelle->startPayment($this->commande());
            self::fail('Une \LogicException était attendue : le mode réel est refusé.');
        } catch (\LogicException) {
            self::assertSame(0, $appels);
        }
    }
}
