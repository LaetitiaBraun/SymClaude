<?php

declare(strict_types=1);

namespace App\Tests\Functional\Paiement;

use App\Exception\StripeApiException;
use App\Payment\Stripe\PaymentIntentStripe;
use App\Payment\Stripe\RemboursementStripe;
use App\Payment\Stripe\SessionCheckout;
use App\Payment\Stripe\SessionCheckoutLue;
use App\Payment\Stripe\StripeApi;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Doublure de `StripeApi` pour les tests : aucun appel réseau, les appels reçus sont enregistrés.
 *
 * Elle remplace `StripeApi` dans tout le conteneur de test (`when@test` de `config/services.yaml`) : les tests
 * fonctionnels redémarrent le noyau entre les requêtes, l'état est donc statique et remis à zéro par `reinitialiser()`.
 * Garde-fou : aucun test ne peut joindre le vrai Stripe.
 *
 * Les PaymentIntent et les sessions « existant chez Stripe » sont déclarés par `autoriser()` et `session()` ;
 * capture et annulation en modifient l'état, comme Stripe (la capture rejouée avec la même clé renvoie la même réponse).
 */
final class DoublureStripeApi extends StripeApi
{
    /** @var list<array{parametres: array<string, mixed>, cle: string}> sessions créées */
    public static array $appels = [];

    /** @var list<string> identifiants lus (`pi_…` ou `cs_…`), dans l'ordre */
    public static array $lectures = [];

    /** @var list<array{id: string, cle: string}> */
    public static array $captures = [];

    /** @var list<array{id: string, cle: string}> */
    public static array $annulations = [];

    /** @var list<array{id: string, cle: string, commande: string}> remboursements demandés (`id` = PaymentIntent) */
    public static array $remboursements = [];

    /** @var array<string, PaymentIntentStripe> */
    public static array $intents = [];

    /** @var array<string, SessionCheckoutLue> */
    public static array $sessions = [];

    /** @var array<string, PaymentIntentStripe> réponses de capture par clé d'idempotence */
    private static array $reponsesDeCapture = [];

    public static ?StripeApiException $echec = null;
    public static ?StripeApiException $echecLecture = null;
    public static ?StripeApiException $echecCapture = null;
    public static ?StripeApiException $echecAnnulation = null;
    public static ?StripeApiException $echecRemboursement = null;

    /** Statut de la réponse au remboursement (`succeeded`, `pending`, `failed`…). */
    public static string $statutRemboursement = 'succeeded';

    /** @var array<string, RemboursementStripe> réponses de remboursement par clé d'idempotence */
    private static array $reponsesDeRemboursement = [];

    /** Simule une capture réussie chez Stripe dont la réponse est perdue (avec `$echecCapture`). */
    public static bool $captureAboutieMalgreEchec = false;

    /** Échec de lecture des PaymentIntent seulement après une capture tentée. */
    public static ?StripeApiException $echecLectureApresCapture = null;

    public static function reinitialiser(): void
    {
        self::$appels = self::$lectures = self::$captures = self::$annulations = self::$remboursements = self::$reponsesDeRemboursement = self::$intents = self::$sessions = self::$reponsesDeCapture = [];
        self::$echec = self::$echecLecture = self::$echecCapture = self::$echecAnnulation = self::$echecRemboursement = self::$echecLectureApresCapture = null;
        self::$statutRemboursement = 'succeeded';
        self::$captureAboutieMalgreEchec = false;
    }

    /** Déclare un PaymentIntent autorisé chez Stripe (`requires_capture`). */
    public static function autoriser(string $id, string $commande, int $montant, string $devise = 'eur', ?string $commandeMetadonnee = null): PaymentIntentStripe
    {
        return self::$intents[$id] = new PaymentIntentStripe($id, 'requires_capture', $montant, $montant, 0, $devise, $commandeMetadonnee ?? $commande, false);
    }

    /** Déclare un PaymentIntent déjà capturé (rejeu après une transaction annulée). */
    public static function capture(string $id, string $commande, int $montant): PaymentIntentStripe
    {
        return self::$intents[$id] = new PaymentIntentStripe($id, 'succeeded', $montant, 0, $montant, 'eur', $commande, false);
    }

    /** Déclare une session Checkout terminée chez Stripe. */
    public static function session(string $id, string $commande, ?string $paymentIntent, string $statut = 'complete'): SessionCheckoutLue
    {
        return self::$sessions[$id] = new SessionCheckoutLue($id, $statut, $paymentIntent, $commande, false);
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

    public function lireSession(string $id): SessionCheckoutLue
    {
        self::$lectures[] = $id;

        return self::$echecLecture instanceof StripeApiException ? throw self::$echecLecture : (self::$sessions[$id] ?? throw new StripeApiException(404, 'resource_missing'));
    }

    public function lirePaymentIntent(string $id): PaymentIntentStripe
    {
        self::$lectures[] = $id;

        if (self::$echecLectureApresCapture instanceof StripeApiException && [] !== self::$captures) {
            throw self::$echecLectureApresCapture;
        }

        return self::$echecLecture instanceof StripeApiException ? throw self::$echecLecture : (self::$intents[$id] ?? throw new StripeApiException(404, 'resource_missing'));
    }

    public function capturerPaymentIntent(string $id, string $cleIdempotence): PaymentIntentStripe
    {
        self::$captures[] = ['id' => $id, 'cle' => $cleIdempotence];

        if (null !== self::$echecCapture) {
            if (self::$captureAboutieMalgreEchec && isset(self::$intents[$id])) {
                $intent = self::$intents[$id];
                self::$intents[$id] = new PaymentIntentStripe($id, 'succeeded', $intent->amount, 0, $intent->amount, $intent->currency, $intent->commande, false);
            }

            throw self::$echecCapture;
        }
        if (isset(self::$reponsesDeCapture[$cleIdempotence])) {
            return self::$reponsesDeCapture[$cleIdempotence];
        }

        $intent = self::$intents[$id] ?? throw new StripeApiException(404, 'resource_missing');
        if ('requires_capture' !== $intent->status) {
            throw new StripeApiException(400, 'payment_intent_unexpected_state');
        }

        return self::$reponsesDeCapture[$cleIdempotence] = self::$intents[$id] = new PaymentIntentStripe(
            $id, 'succeeded', $intent->amount, 0, $intent->amount, $intent->currency, $intent->commande, false,
        );
    }

    public function annulerPaymentIntent(string $id, string $cleIdempotence): PaymentIntentStripe
    {
        self::$annulations[] = ['id' => $id, 'cle' => $cleIdempotence];

        if (null !== self::$echecAnnulation) {
            throw self::$echecAnnulation;
        }

        $intent = self::$intents[$id] ?? throw new StripeApiException(404, 'resource_missing');
        if ('requires_capture' !== $intent->status) {
            throw new StripeApiException(400, 'payment_intent_unexpected_state');
        }

        return self::$intents[$id] = new PaymentIntentStripe($id, 'canceled', $intent->amount, 0, 0, $intent->currency, $intent->commande, false);
    }

    public function creerRemboursement(string $paymentIntent, string $cleIdempotence, string $commande): RemboursementStripe
    {
        self::$remboursements[] = ['id' => $paymentIntent, 'cle' => $cleIdempotence, 'commande' => $commande];

        if (null !== self::$echecRemboursement) {
            throw self::$echecRemboursement;
        }
        if (isset(self::$reponsesDeRemboursement[$cleIdempotence])) {
            return self::$reponsesDeRemboursement[$cleIdempotence]; // Même clé : même réponse, pas de second remboursement.
        }

        $intent = self::$intents[$paymentIntent] ?? throw new StripeApiException(404, 'resource_missing');
        if ('succeeded' !== $intent->status) {
            throw new StripeApiException(400, 'charge_not_refundable');
        }

        return self::$reponsesDeRemboursement[$cleIdempotence] = new RemboursementStripe('re_test_'.\count(self::$reponsesDeRemboursement), self::$statutRemboursement, $intent->amount);
    }
}
