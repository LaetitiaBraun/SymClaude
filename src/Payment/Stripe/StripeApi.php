<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

use App\Exception\StripeApiException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Adaptateur de l'API Stripe (ADR 0013 § 8) : `HttpClient` de Symfony, sans SDK. Le client `stripe.client`
 * porte l'adresse de base, la clé, la version d'API épinglée et les délais (voir `config/packages/framework.yaml`).
 *
 * Mode test seulement : toute clé qui ne commence pas par `sk_test_` ou `rk_test_` est refusée avant tout appel.
 * Les écritures portent une clé d'idempotence ; seules elles sont rejouées (3 essais au plus, 2 pour la capture) après une
 * erreur réseau, un 429 ou un 5xx. Le corps des réponses d'erreur n'est jamais conservé ni journalisé.
 * Lectures (session, PaymentIntent) : rejouables sans clé, elles ne changent rien chez Stripe. Le remboursement
 * (clé d'idempotence obligatoire, valable 24 h chez Stripe) est rejoué comme les autres écritures. Les identifiants reçus (dont `session_id` de la page de retour, saisi par la cliente) sont validés
 * avant d'entrer dans un chemin d'URL.
 *
 * Classe non finale : substituée par une doublure dans les tests, qui n'appellent jamais le réseau.
 */
class StripeApi
{
    private const PREFIXES_DE_CLE_ADMIS = ['sk_test_', 'rk_test_'];

    /** Nombre total d'essais d'une lecture ou d'une écriture rejouable (création de session, annulation). */
    private const ESSAIS = 3;

    /**
     * Nombre total d'essais de la capture : 2 seulement. Avec les délais du client, 3 essais dépasseraient la durée
     * d'une requête de webhook ou de page de retour ; l'issue restée incertaine est traitée par une relecture du
     * PaymentIntent (OrderCaptureSubscriber, TraitementEvenementStripe).
     */
    private const ESSAIS_CAPTURE = 2;

    public function __construct(
        #[Autowire(service: 'stripe.client')]
        private readonly HttpClientInterface $client,
        #[Autowire(env: 'default::STRIPE_SECRET_KEY')]
        private readonly ?string $cleSecrete = null,
    ) {
    }

    /**
     * Crée une session Checkout. `$parametres` est encodé en `application/x-www-form-urlencoded` (tableaux imbriqués
     * `a[b][c]=…`) ; seuls des entiers, des chaînes et des tableaux y figurent (aucun booléen, aucun flottant).
     *
     * @param array<string, mixed> $parametres
     *
     * @throws StripeApiException
     * @throws \LogicException    clé absente ou qui n'est pas une clé de test
     */
    public function creerSessionCheckout(array $parametres, string $cleIdempotence): SessionCheckout
    {
        $donnees = $this->ecrire('/v1/checkout/sessions', $parametres, $cleIdempotence);

        $id = $donnees['id'] ?? null;
        $url = $donnees['url'] ?? null;
        if (!\is_string($id) || '' === $id || !\is_string($url) || '' === $url) {
            throw new StripeApiException(200);
        }

        return new SessionCheckout($id, $url);
    }

    /**
     * Relit une session Checkout (la réponse seule fait foi, jamais l'adresse de retour ni la charge utile d'un webhook).
     *
     * @throws StripeApiException
     * @throws \InvalidArgumentException identifiant qui n'a pas la forme attendue
     */
    public function lireSession(string $id): SessionCheckoutLue
    {
        self::verifierIdentifiant($id, 'cs_');

        return SessionCheckoutLue::depuis($this->appeler('GET', '/v1/checkout/sessions/'.$id));
    }

    /**
     * @throws StripeApiException
     * @throws \InvalidArgumentException identifiant qui n'a pas la forme attendue
     */
    public function lirePaymentIntent(string $id): PaymentIntentStripe
    {
        self::verifierIdentifiant($id, 'pi_');

        return PaymentIntentStripe::depuis($this->appeler('GET', '/v1/payment_intents/'.$id));
    }

    /**
     * Capture l'autorisation (montant total), en 2 essais au plus. Clé d'idempotence `capture-<pi>`, propre au
     * PaymentIntent (jamais à la commande : deux sessions successives ont deux clés) : un rejeu dans les 24 h renvoie
     * la même réponse au lieu d'échouer. Une exception à `estIncertaine()` signifie que la capture a pu aboutir.
     *
     * @throws StripeApiException
     * @throws \InvalidArgumentException identifiant qui n'a pas la forme attendue
     */
    public function capturerPaymentIntent(string $id, string $cleIdempotence): PaymentIntentStripe
    {
        self::verifierIdentifiant($id, 'pi_');

        return PaymentIntentStripe::depuis($this->appeler('POST', '/v1/payment_intents/'.$id.'/capture', [], $cleIdempotence, self::ESSAIS_CAPTURE));
    }

    /**
     * Libère l'autorisation non capturée : aucun débit, aucun remboursement. Clé `cancel-<pi>`.
     *
     * @throws StripeApiException
     * @throws \InvalidArgumentException identifiant qui n'a pas la forme attendue
     */
    public function annulerPaymentIntent(string $id, string $cleIdempotence): PaymentIntentStripe
    {
        self::verifierIdentifiant($id, 'pi_');

        return PaymentIntentStripe::depuis($this->appeler('POST', '/v1/payment_intents/'.$id.'/cancel', [], $cleIdempotence));
    }

    /**
     * Rembourse en totalité un PaymentIntent capturé (aucun montant envoyé : Stripe rend ce qui a été encaissé).
     * La clé d'idempotence rend l'appel rejouable sans double remboursement (24 h) ; la métadonnée `commande`
     * (UUID, seule donnée de la boutique envoyée) permet de relier un événement d'échec à la commande.
     *
     * @throws StripeApiException
     * @throws \InvalidArgumentException identifiant qui n'a pas la forme attendue
     */
    public function creerRemboursement(string $paymentIntent, string $cleIdempotence, string $commande): RemboursementStripe
    {
        self::verifierIdentifiant($paymentIntent, 'pi_');

        return RemboursementStripe::depuis($this->ecrire('/v1/refunds', [
            'payment_intent' => $paymentIntent,
            'metadata' => ['commande' => $commande],
        ], $cleIdempotence));
    }

    /**
     * @param array<string, mixed> $parametres
     *
     * @return array<string, mixed>
     */
    private function ecrire(string $chemin, array $parametres, string $cleIdempotence): array
    {
        return $this->appeler('POST', $chemin, $parametres, $cleIdempotence);
    }

    /**
     * Une requête est rejouée (réseau, 429, 5xx) seulement si elle est une lecture ou porte une clé d'idempotence.
     *
     * @param array<string, mixed> $parametres
     *
     * @return array<string, mixed>
     */
    private function appeler(string $methode, string $chemin, array $parametres = [], ?string $cleIdempotence = null, int $essais = self::ESSAIS): array
    {
        $this->verifierLaCle();

        $options = [];
        if (null !== $cleIdempotence) {
            $options['headers'] = ['Idempotency-Key' => $cleIdempotence];
        }
        if ('POST' === $methode) {
            $options['body'] = $parametres;
        }
        $rejouable = 'GET' === $methode || null !== $cleIdempotence;

        $derniere = new StripeApiException(0);
        for ($essai = 1; $essai <= ($rejouable ? $essais : 1); ++$essai) {
            try {
                $reponse = $this->client->request($methode, $chemin, $options);
                $statut = $reponse->getStatusCode();

                if ($statut < 400) {
                    return $reponse->toArray(false);
                }

                try {
                    $corps = $reponse->toArray(false);
                } catch (ExceptionInterface) {
                    $corps = []; // Corps absent ou qui n'est pas du JSON : seul le statut compte.
                }
                $code = $this->codeDErreur($corps);
                $derniere = new StripeApiException($statut, $code);
                if (429 !== $statut && $statut < 500) {
                    throw $derniere; // Erreur du client : inutile de rejouer.
                }
            } catch (StripeApiException $e) {
                throw $e;
            } catch (ExceptionInterface $e) {
                // Réseau, délai ou réponse illisible : rejouable seulement si le nouvel essai est sans danger.
                $derniere = new StripeApiException(0, null, $e);
            }
        }

        throw $derniere;
    }

    /**
     * @throws \InvalidArgumentException identifiant qui n'a pas la forme `<préfixe>…` (lettres, chiffres, `_`)
     */
    private static function verifierIdentifiant(string $id, string $prefixe): void
    {
        if (1 !== preg_match('/^'.$prefixe.'[A-Za-z0-9_]{1,250}\z/', $id)) {
            throw new \InvalidArgumentException('Identifiant Stripe invalide.');
        }
    }

    private function verifierLaCle(): void
    {
        foreach (self::PREFIXES_DE_CLE_ADMIS as $prefixe) {
            if (null !== $this->cleSecrete && str_starts_with($this->cleSecrete, $prefixe)) {
                return;
            }
        }

        throw new \LogicException('STRIPE_SECRET_KEY doit être une clé de test Stripe (sk_test_… ou rk_test_…) : le mode réel est refusé.');
    }

    /**
     * @param array<string, mixed> $corps
     */
    private function codeDErreur(array $corps): ?string
    {
        $erreur = $corps['error'] ?? null;
        $code = \is_array($erreur) ? ($erreur['code'] ?? null) : null;

        return \is_string($code) ? $code : null;
    }
}
