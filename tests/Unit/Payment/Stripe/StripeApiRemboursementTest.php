<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment\Stripe;

use App\Exception\StripeApiException;
use App\Payment\Stripe\RemboursementStripe;
use App\Payment\Stripe\StripeApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Remboursement par l'API Stripe (ADR 0013 § 7) : aucun appel réseau, `MockHttpClient` enregistre les requêtes.
 */
#[CoversClass(StripeApi::class)]
#[CoversClass(RemboursementStripe::class)]
final class StripeApiRemboursementTest extends TestCase
{
    private const COMMANDE = '019b0000-0000-7000-8000-000000000001';
    private const REMBOURSEMENT_OK = '{"id":"re_test_1","status":"succeeded","amount":1650000,"currency":"eur"}';

    /**
     * @param list<MockResponse|\Throwable>                     $reponses
     * @param list<array{string, string, array<string, mixed>}> $requetes
     */
    private function api(array $reponses, array &$requetes = []): StripeApi
    {
        $client = new MockHttpClient(static function (string $methode, string $url, array $options) use (&$reponses, &$requetes): MockResponse {
            $requetes[] = [$methode, $url, $options];
            $suivante = array_shift($reponses);
            if ($suivante instanceof \Throwable) {
                throw $suivante;
            }

            return $suivante ?? new MockResponse('{}', ['http_code' => 500]);
        }, 'https://api.stripe.com');

        return new StripeApi($client, 'sk_test_factice');
    }

    #[Test]
    public function leRemboursementEstUnPostTotalSansMontantAvecCleDIdempotenceEtMetadonneeCommande(): void
    {
        $requetes = [];
        $api = $this->api([new MockResponse(self::REMBOURSEMENT_OK)], $requetes);

        $remboursement = $api->creerRemboursement('pi_test_1', 'refund-'.self::COMMANDE, self::COMMANDE);

        self::assertSame('re_test_1', $remboursement->id);
        self::assertSame(1_650_000, $remboursement->amount);
        self::assertTrue($remboursement->estAccepte());
        self::assertCount(1, $requetes);
        [$methode, $url, $options] = $requetes[0];
        self::assertSame('POST', $methode);
        self::assertSame('https://api.stripe.com/v1/refunds', $url);
        self::assertContains('Idempotency-Key: refund-'.self::COMMANDE, $options['headers']);
        parse_str((string) $options['body'], $corps);
        self::assertSame('pi_test_1', $corps['payment_intent']);
        self::assertSame(self::COMMANDE, $corps['metadata']['commande']);
        self::assertArrayNotHasKey('amount', $corps, 'Remboursement total : aucun montant envoyé.');
    }

    #[Test]
    public function uneErreurDuClientNEstPasRejoueeEtEstCertaine(): void
    {
        $requetes = [];
        $api = $this->api([new MockResponse('{"error":{"code":"charge_already_refunded"}}', ['http_code' => 400])], $requetes);

        try {
            $api->creerRemboursement('pi_test_1', 'refund-x', self::COMMANDE);
            self::fail('Une StripeApiException était attendue.');
        } catch (StripeApiException $e) {
            self::assertSame(400, $e->statutHttp);
            self::assertSame('charge_already_refunded', $e->codeStripe);
            self::assertFalse($e->estIncertaine());
            self::assertCount(1, $requetes);
        }
    }

    #[Test]
    public function uneErreurSerieuseEstRejoueeAvecLaMemeCleEtLeSuccesFinalEstRenvoye(): void
    {
        $requetes = [];
        $api = $this->api([new MockResponse('{}', ['http_code' => 503]), new MockResponse(self::REMBOURSEMENT_OK)], $requetes);

        $remboursement = $api->creerRemboursement('pi_test_1', 'refund-k', self::COMMANDE);

        self::assertSame('re_test_1', $remboursement->id);
        self::assertCount(2, $requetes);
        self::assertContains('Idempotency-Key: refund-k', $requetes[0][2]['headers']);
        self::assertContains('Idempotency-Key: refund-k', $requetes[1][2]['headers']);
    }

    #[Test]
    public function unDelaiDepasseApresTroisEssaisEstUneIssueIncertaine(): void
    {
        $requetes = [];
        $api = $this->api([new TimeoutException('délai'), new TimeoutException('délai'), new TimeoutException('délai')], $requetes);

        try {
            $api->creerRemboursement('pi_test_1', 'refund-k', self::COMMANDE);
            self::fail('Une StripeApiException était attendue.');
        } catch (StripeApiException $e) {
            self::assertSame(0, $e->statutHttp);
            self::assertTrue($e->estIncertaine());
            self::assertCount(3, $requetes);
        }
    }

    #[Test]
    public function uneErreur5xxPersistanteEstIncertaine(): void
    {
        $api = $this->api([new MockResponse('{}', ['http_code' => 500]), new MockResponse('{}', ['http_code' => 502]), new MockResponse('{}', ['http_code' => 500])]);

        try {
            $api->creerRemboursement('pi_test_1', 'refund-k', self::COMMANDE);
            self::fail('Une StripeApiException était attendue.');
        } catch (StripeApiException $e) {
            self::assertTrue($e->estIncertaine());
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function statuts(): iterable
    {
        yield 'succeeded' => ['succeeded', true];
        yield 'pending' => ['pending', true];
        yield 'failed' => ['failed', false];
        yield 'canceled' => ['canceled', false];
        yield 'requires_action' => ['requires_action', false];
    }

    #[Test]
    #[DataProvider('statuts')]
    public function seulsLesStatutsSucceededEtPendingSontAcceptes(string $statut, bool $attendu): void
    {
        $api = $this->api([new MockResponse('{"id":"re_test_2","status":"'.$statut.'","amount":100}')]);

        self::assertSame($attendu, $api->creerRemboursement('pi_test_1', 'refund-k', self::COMMANDE)->estAccepte());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reponsesInvalides(): iterable
    {
        yield 'montant décimal' => ['{"id":"re_1","status":"succeeded","amount":16500.5}'];
        yield 'montant chaîne' => ['{"id":"re_1","status":"succeeded","amount":"100"}'];
        yield 'identifiant sans préfixe' => ['{"id":"x_1","status":"succeeded","amount":100}'];
        yield 'sans statut' => ['{"id":"re_1","amount":100}'];
    }

    #[Test]
    #[DataProvider('reponsesInvalides')]
    public function uneReponseQuiNaPasLaFormeAttendueEstRejetee(string $json): void
    {
        $api = $this->api([new MockResponse($json)]);

        try {
            $api->creerRemboursement('pi_test_1', 'refund-k', self::COMMANDE);
            self::fail('Une StripeApiException était attendue.');
        } catch (StripeApiException $e) {
            self::assertTrue($e->estIncertaine(), 'Réponse 2xx illisible : l\'issue est incertaine.');
        }
    }

    #[Test]
    public function unPaymentIntentInvalideNEntrePasDansLUrl(): void
    {
        $requetes = [];
        $api = $this->api([new MockResponse(self::REMBOURSEMENT_OK)], $requetes);

        $this->expectException(\InvalidArgumentException::class);
        try {
            $api->creerRemboursement("pi_x\n", 'refund-k', self::COMMANDE);
        } finally {
            self::assertSame([], $requetes);
        }
    }
}
