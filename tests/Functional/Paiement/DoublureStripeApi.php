<?php

declare(strict_types=1);

namespace App\Tests\Functional\Paiement;

use App\Exception\StripeApiException;
use App\Payment\Stripe\SessionCheckout;
use App\Payment\Stripe\StripeApi;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Doublure de `StripeApi` pour les tests : aucun appel réseau, les paramètres reçus sont enregistrés.
 *
 * Elle remplace `StripeApi` dans tout le conteneur de test (`when@test` de `config/services.yaml`) : les tests
 * fonctionnels redémarrent le noyau entre les requêtes, l'état est donc statique et remis à zéro par `reinitialiser()`.
 * Garde-fou : aucun test ne peut joindre le vrai Stripe.
 */
final class DoublureStripeApi extends StripeApi
{
    /** @var list<array{parametres: array<string, mixed>, cle: string}> */
    public static array $appels = [];

    public static ?StripeApiException $echec = null;

    public static function reinitialiser(): void
    {
        self::$appels = [];
        self::$echec = null;
    }

    public function __construct()
    {
        parent::__construct(new MockHttpClient(), 'sk_test_factice');
    }

    public function creerSessionCheckout(array $parametres, string $cleIdempotence): SessionCheckout
    {
        self::$appels[] = ['parametres' => $parametres, 'cle' => $cleIdempotence];

        if (null !== self::$echec) {
            throw self::$echec;
        }

        return new SessionCheckout('cs_test_doublure', 'https://checkout.stripe.com/c/pay/cs_test_doublure');
    }
}
