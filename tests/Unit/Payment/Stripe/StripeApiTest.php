<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment\Stripe;

use App\Exception\StripeApiException;
use App\Payment\Stripe\StripeApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Aucun appel réseau : `MockHttpClient` enregistre les requêtes et renvoie des réponses fabriquées.
 */
#[CoversClass(StripeApi::class)]
#[CoversClass(StripeApiException::class)]
final class StripeApiTest extends TestCase
{
    private const SESSION_OK = '{"id":"cs_test_a1","url":"https://checkout.stripe.com/c/pay/cs_test_a1"}';

    /**
     * @param list<MockResponse|\Throwable>                     $reponses
     * @param list<array{string, string, array<string, mixed>}> $requetes capture : méthode, URL, options
     */
    private function api(array $reponses, ?string $cle = 'sk_test_factice', array &$requetes = []): StripeApi
    {
        $client = new MockHttpClient(static function (string $methode, string $url, array $options) use (&$reponses, &$requetes): MockResponse {
            $requetes[] = [$methode, $url, $options];
            $suivante = array_shift($reponses);
            if ($suivante instanceof \Throwable) {
                throw $suivante;
            }

            return $suivante ?? new MockResponse('{}', ['http_code' => 500]);
        }, 'https://api.stripe.com');

        return new StripeApi($client, $cle);
    }

    #[Test]
    public function laSessionEstCreeeParUnPostFormulaireAvecUneCleDIdempotence(): void
    {
        $requetes = [];
        $api = $this->api([new MockResponse(self::SESSION_OK)], requetes: $requetes);

        $session = $api->creerSessionCheckout([
            'mode' => 'payment',
            'metadata' => ['commande' => 'abc'],
            'line_items' => [['quantity' => 2, 'price_data' => ['currency' => 'eur', 'unit_amount' => 1650000]]],
        ], 'checkout-abc-1');

        self::assertSame('cs_test_a1', $session->id);
        self::assertSame('https://checkout.stripe.com/c/pay/cs_test_a1', $session->url);
        self::assertCount(1, $requetes);
        [$methode, $url, $options] = $requetes[0];
        self::assertSame('POST', $methode);
        self::assertSame('https://api.stripe.com/v1/checkout/sessions', $url);
        self::assertContains('Idempotency-Key: checkout-abc-1', $options['headers']);
        self::assertContains('Content-Type: application/x-www-form-urlencoded', $options['headers']);
        parse_str((string) $options['body'], $corps);
        self::assertSame('payment', $corps['mode']);
        self::assertSame('abc', $corps['metadata']['commande']);
        self::assertSame('1650000', $corps['line_items'][0]['price_data']['unit_amount'], 'Entier, jamais un flottant : 1650000 et non 1.65E+6.');
        self::assertSame('2', $corps['line_items'][0]['quantity']);
    }

    #[Test]
    #[DataProvider('clesRefusees')]
    public function uneCleQuiNEstPasUneCleDeTestEstRefuseeAvantToutAppel(?string $cle): void
    {
        $requetes = [];
        $api = $this->api([new MockResponse(self::SESSION_OK)], $cle, $requetes);

        try {
            $api->creerSessionCheckout(['mode' => 'payment'], 'k');
            self::fail('Une \LogicException était attendue.');
        } catch (\LogicException $e) {
            self::assertSame([], $requetes, 'Aucune requête ne doit partir avec une clé refusée.');
            if (null !== $cle && '' !== $cle) {
                self::assertStringNotContainsString($cle, $e->getMessage(), 'La clé ne figure pas dans le message.');
            }
        }
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function clesRefusees(): iterable
    {
        yield 'sk_live' => ['sk_live_abcdef'];
        yield 'rk_live' => ['rk_live_abcdef'];
        yield 'vide' => [''];
        yield 'absente' => [null];
        yield 'clé publiable' => ['pk_test_abcdef'];
        yield 'préfixe au milieu' => ['x_sk_test_abc'];
        yield 'secret de webhook' => ['whsec_abc'];
    }

    #[Test]
    #[DataProvider('clesAdmises')]
    public function lesClesDeTestSontAcceptees(string $cle): void
    {
        $session = $this->api([new MockResponse(self::SESSION_OK)], $cle)->creerSessionCheckout(['mode' => 'payment'], 'k');

        self::assertSame('cs_test_a1', $session->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function clesAdmises(): iterable
    {
        yield 'sk_test' => ['sk_test_abcdef'];
        yield 'rk_test' => ['rk_test_abcdef'];
    }

    #[Test]
    public function uneErreurDuClientNEstPasRejoueeEtPorteLeCodeStripe(): void
    {
        $requetes = [];
        $api = $this->api([new MockResponse('{"error":{"code":"amount_too_large","message":"détail à ne pas garder"}}', ['http_code' => 400])], requetes: $requetes);

        try {
            $api->creerSessionCheckout(['mode' => 'payment'], 'k');
            self::fail('Une StripeApiException était attendue.');
        } catch (StripeApiException $e) {
            self::assertSame(400, $e->statutHttp);
            self::assertSame('amount_too_large', $e->codeStripe);
            self::assertStringNotContainsString('détail', $e->getMessage(), 'Le corps de la réponse n\'est jamais conservé.');
            self::assertCount(1, $requetes, 'Un 4xx n\'est pas rejoué.');
        }
    }

    #[Test]
    public function uneErreurSerieuseEstRejoueeAvecLaMemeCleDIdempotenceJusquaReussite(): void
    {
        $requetes = [];
        $api = $this->api([
            new MockResponse('', ['http_code' => 503]),
            new MockResponse('{"error":{}}', ['http_code' => 429]),
            new MockResponse(self::SESSION_OK),
        ], requetes: $requetes);

        $session = $api->creerSessionCheckout(['mode' => 'payment'], 'checkout-abc-1');

        self::assertSame('cs_test_a1', $session->id);
        self::assertCount(3, $requetes);
        foreach ($requetes as [, , $options]) {
            self::assertContains('Idempotency-Key: checkout-abc-1', $options['headers'], 'Chaque nouvel essai rejoue la même clé.');
        }
    }

    #[Test]
    public function lesNouveauxEssaisSontBornesEtLEchecFinalEstUneStripeApiException(): void
    {
        $requetes = [];
        $api = $this->api([
            new MockResponse('', ['http_code' => 500]),
            new MockResponse('<html>', ['http_code' => 502]),
            new MockResponse('', ['http_code' => 500]),
            new MockResponse(self::SESSION_OK),
        ], requetes: $requetes);

        try {
            $api->creerSessionCheckout(['mode' => 'payment'], 'k');
            self::fail('Une StripeApiException était attendue.');
        } catch (StripeApiException $e) {
            self::assertSame(500, $e->statutHttp);
            self::assertCount(3, $requetes, 'Trois essais au plus.');
        }
    }

    #[Test]
    public function uneErreurReseauEstRejoueeParLaCleDIdempotencePuisSignalee(): void
    {
        $requetes = [];
        $api = $this->api([new TransportException('délai'), new TransportException('délai'), new TransportException('délai')], requetes: $requetes);

        try {
            $api->creerSessionCheckout(['mode' => 'payment'], 'k');
            self::fail('Une StripeApiException était attendue.');
        } catch (StripeApiException $e) {
            self::assertSame(0, $e->statutHttp, 'Statut 0 : l\'appel n\'a pas abouti.');
            self::assertInstanceOf(TransportException::class, $e->getPrevious());
            self::assertCount(3, $requetes);
        }
    }

    #[Test]
    public function uneReponseSansUrlEstUneErreur(): void
    {
        $this->expectException(StripeApiException::class);

        $this->api([new MockResponse('{"id":"cs_test_a1"}')])->creerSessionCheckout(['mode' => 'payment'], 'k');
    }
}
