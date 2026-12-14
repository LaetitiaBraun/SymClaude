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
 * Les écritures portent une clé d'idempotence ; seules elles sont rejouées (deux nouveaux essais au plus) après une
 * erreur réseau, un 429 ou un 5xx. Le corps des réponses d'erreur n'est jamais conservé ni journalisé.
 * Les autres appels (lecture et capture du PaymentIntent, remboursement) arrivent aux lots 2 et 3.
 *
 * Classe non finale : substituée par une doublure dans les tests, qui n'appellent jamais le réseau.
 */
class StripeApi
{
    private const PREFIXES_DE_CLE_ADMIS = ['sk_test_', 'rk_test_'];

    /** Nombre total d'essais d'une écriture rejouable. */
    private const ESSAIS = 3;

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
     * @param array<string, mixed> $parametres
     *
     * @return array<string, mixed>
     */
    private function ecrire(string $chemin, array $parametres, string $cleIdempotence): array
    {
        $this->verifierLaCle();

        $options = [
            'headers' => ['Idempotency-Key' => $cleIdempotence],
            'body' => $parametres,
        ];

        $derniere = new StripeApiException(0);
        for ($essai = 1; $essai <= self::ESSAIS; ++$essai) {
            try {
                $reponse = $this->client->request('POST', $chemin, $options);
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
                // Réseau, délai ou réponse illisible : la clé d'idempotence rend le nouvel essai sans danger.
                $derniere = new StripeApiException(0, null, $e);
            }
        }

        throw $derniere;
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
