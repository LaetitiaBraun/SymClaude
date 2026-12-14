<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment\Stripe;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\Langue;
use App\Exception\PaiementIndisponibleException;
use App\Payment\Stripe\ParametresCheckout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(ParametresCheckout::class)]
final class ParametresCheckoutTest extends TestCase
{
    private const INSTANT = '2026-12-14 12:00:00';

    private function constructeur(): ParametresCheckout
    {
        $generateur = $this->createStub(UrlGeneratorInterface::class);
        $generateur->method('generate')->willReturnCallback(
            static fn (string $route, array $parametres): string => \sprintf(
                '/%s/commande/%s/%s',
                $parametres['_locale'],
                $parametres['id'],
                'app_commande_paiement_termine' === $route ? 'paiement-termine' : 'paiement-interrompu',
            ),
        );

        return new ParametresCheckout($generateur, new MockClock(self::INSTANT), 'https://demo.example/');
    }

    private function commande(Langue $langue = Langue::Francais, int $prix = 1_650_000, int $quantite = 2): Order
    {
        $piano = (new Product())->setName('Piano à queue Aubade')->setPriceInCents($prix);
        $commande = new Order(new User(), $langue);
        $commande->addItem($piano, $quantite);

        return $commande;
    }

    #[Test]
    public function laSessionEstEnPaiementAvecCaptureManuelleEtLUuidEnSeuleMetadonnee(): void
    {
        $commande = $this->commande();
        $uuid = $commande->getId()->toRfc4122();

        $p = $this->constructeur()->construire($commande);

        self::assertSame('payment', $p['mode']);
        self::assertSame('manual', $p['payment_intent_data']['capture_method']);
        self::assertSame(['commande' => $uuid], $p['metadata']);
        self::assertSame(['commande' => $uuid], $p['payment_intent_data']['metadata']);
        self::assertSame($uuid, $p['client_reference_id']);
        self::assertArrayNotHasKey('customer_email', $p, 'L\'email de la cliente n\'est pas transmis.');
        self::assertArrayNotHasKey('customer', $p);
    }

    #[Test]
    public function lesLignesViennentDuSnapshotEnCentimesEntiers(): void
    {
        $p = $this->constructeur()->construire($this->commande(prix: 1_650_000, quantite: 2));

        self::assertCount(1, $p['line_items']);
        $ligne = $p['line_items'][0];
        self::assertSame(2, $ligne['quantity']);
        self::assertSame('eur', $ligne['price_data']['currency']);
        self::assertSame(1_650_000, $ligne['price_data']['unit_amount']);
        self::assertSame('Piano à queue Aubade', $ligne['price_data']['product_data']['name']);
        self::assertArrayNotHasKey('images', $ligne['price_data']['product_data']);
        self::assertArrayNotHasKey('description', $ligne['price_data']['product_data']);
    }

    #[Test]
    public function laLangueDeLaCommandeFixeLaLocaleDeLaPageHebergee(): void
    {
        self::assertSame('fr', $this->constructeur()->construire($this->commande(Langue::Francais))['locale']);
        self::assertSame('en-GB', $this->constructeur()->construire($this->commande(Langue::Anglais))['locale']);
        self::assertSame('ja', $this->constructeur()->construire($this->commande(Langue::Japonais))['locale']);
    }

    #[Test]
    #[DataProvider('langues')]
    public function lesAdressesDeRetourSontAbsoluesSurDefaultUriDansLaLangueDeLaCommande(Langue $langue): void
    {
        $commande = $this->commande($langue);
        $uuid = $commande->getId()->toRfc4122();

        $p = $this->constructeur()->construire($commande);

        self::assertSame(\sprintf('https://demo.example/%s/commande/%s/paiement-termine?session_id={CHECKOUT_SESSION_ID}', $langue->value, $uuid), $p['success_url']);
        self::assertSame(\sprintf('https://demo.example/%s/commande/%s/paiement-interrompu', $langue->value, $uuid), $p['cancel_url']);
    }

    /**
     * @return iterable<string, array{Langue}>
     */
    public static function langues(): iterable
    {
        foreach (Langue::cases() as $langue) {
            yield $langue->value => [$langue];
        }
    }

    #[Test]
    public function laSessionExpireUneHeureApresLInstant(): void
    {
        $p = $this->constructeur()->construire($this->commande());

        self::assertSame((new MockClock(self::INSTANT))->now()->getTimestamp() + 3600, $p['expires_at']);
    }

    #[Test]
    public function unMontantAuDessusDuPlafondDeStripeEstRefuseProprement(): void
    {
        $this->expectException(PaiementIndisponibleException::class);

        $this->constructeur()->construire($this->commande(prix: 50_000_000, quantite: 2));
    }

    #[Test]
    public function unMontantAuPlafondExactEstAccepte(): void
    {
        $p = $this->constructeur()->construire($this->commande(prix: 99_999_999, quantite: 1));

        self::assertSame(99_999_999, $p['line_items'][0]['price_data']['unit_amount']);
    }

    #[Test]
    public function uneCommandeSansLigneEstUneErreurDeLogique(): void
    {
        $this->expectException(\LogicException::class);

        $this->constructeur()->construire(new Order(new User()));
    }

    #[Test]
    public function uneSommeDeLignesDifferenteDuTotalEstUneErreurDeLogique(): void
    {
        $commande = $this->commande();
        // Corruption simulée du total stocké : le contrôle avant envoi doit la détecter.
        (new \ReflectionProperty(Order::class, 'totalInCents'))->setValue($commande, 1);

        $this->expectException(\LogicException::class);

        $this->constructeur()->construire($commande);
    }

    #[Test]
    public function unNomTropLongEstTronquePourStripe(): void
    {
        $piano = (new Product())->setName(str_repeat('é', 255))->setPriceInCents(100);
        $commande = new Order(new User());
        $commande->addItem($piano, 1);

        $nom = $this->constructeur()->construire($commande)['line_items'][0]['price_data']['product_data']['name'];

        self::assertSame(250, mb_strlen($nom));
    }
}
