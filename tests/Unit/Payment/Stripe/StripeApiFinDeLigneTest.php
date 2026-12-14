<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment\Stripe;

use App\Payment\Stripe\ReconciliationRetourStripe;
use App\Payment\Stripe\StripeApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Saut de ligne final dans un identifiant : en PCRE, `$` l'accepte. Le premier test est un garde-fou VERT (le client HTTP
 * refuse l'URL : aucune requête ne part, même si `StripeApi::verifierIdentifiant()` laisse passer « cs_test_a1\n »).
 * Le second est ROUGE tant que le code de production n'est pas corrigé : `ReconciliationRetourStripe::FORMAT_SESSION`
 * (et les formats de `StripeApi::verifierIdentifiant()`, `TraitementEvenementStripe`, `StripeRequestParser`) doivent se
 * terminer par `\z` (ou porter le modificateur `D`).
 */
#[CoversClass(StripeApi::class)]
#[CoversClass(ReconciliationRetourStripe::class)]
final class StripeApiFinDeLigneTest extends TestCase
{
    #[Test]
    public function unIdentifiantAvecUnSautDeLigneFinalNEntrePasDansLUrl(): void
    {
        $chemins = [];
        $client = new MockHttpClient(static function (string $methode, string $url) use (&$chemins): MockResponse {
            $chemins[] = $url;

            return new MockResponse('{}');
        });
        $api = new StripeApi($client, 'sk_test_factice');

        foreach (['lireSession' => "cs_test_a1\n", 'lirePaymentIntent' => "pi_test_1\n"] as $methode => $id) {
            try {
                $api->$methode($id);
            } catch (\InvalidArgumentException) {
                // Comportement attendu.
            } catch (\Throwable) {
                // Réponse `{}` illisible : la requête est partie, ce qui est le défaut démontré.
            }
        }

        self::assertSame([], $chemins, 'Aucune requête ne doit partir pour un identifiant terminé par un saut de ligne.');
    }

    #[Test]
    public function leFormatDeSessionDeLaPageDeRetourRefuseUnSautDeLigneFinal(): void
    {
        self::assertSame(0, preg_match(ReconciliationRetourStripe::FORMAT_SESSION, "cs_test_a1\n"));
        self::assertSame(1, preg_match(ReconciliationRetourStripe::FORMAT_SESSION, 'cs_test_a1'));
    }
}
