<?php

declare(strict_types=1);

namespace App\Webhook;

use App\Routing\PasserelleStripe;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\ChainRequestMatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\MethodRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Client\AbstractRequestParser;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

/**
 * Analyse d'un webhook Stripe (ADR 0013 § 4) : Symfony ne fournit pas de parseur Stripe.
 *
 * 1. Stripe inactif (`PAYMENT_GATEWAY` différent de `stripe`) ou secret vide : 404 (la route existe toujours).
 * 2. Signature : en-tête `Stripe-Signature` `t=<horodatage>,v1=<hex>[,v1=<hex>…]` ; HMAC-SHA256 de « t.corps brut »
 *    avec `STRIPE_WEBHOOK_SECRET`, comparé par `hash_equals()` à chaque `v1` ; tolérance de 300 s de part et d'autre de
 *    l'horloge. Toute anomalie : 406, sans dire laquelle.
 * 3. Mode test seulement : `livemode` doit valoir `false`.
 * 4. Minimisation : le `RemoteEvent` ne garde que des identifiants Stripe, la métadonnée `commande`, le montant, la
 *    devise et le statut. Jamais `customer_details` (email, nom, adresse) : la charge utile transite par Messenger
 *    (`messenger_messages`, file des échecs).
 *
 * Aucun journal ici : ni corps, ni en-tête de signature.
 */
final class StripeRequestParser extends AbstractRequestParser
{
    /** Écart maximal toléré entre l'horodatage signé et l'heure du serveur, en secondes. */
    public const TOLERANCE_EN_SECONDES = 300;

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly PasserelleStripe $passerelle,
    ) {
    }

    protected function getRequestMatcher(): RequestMatcherInterface
    {
        return new ChainRequestMatcher([
            new MethodRequestMatcher('POST'),
            new class implements RequestMatcherInterface {
                public function matches(Request $request): bool
                {
                    return str_starts_with(strtolower((string) $request->headers->get('Content-Type')), 'application/json');
                }
            },
        ]);
    }

    protected function doParse(Request $request, #[\SensitiveParameter] string $secret): RemoteEvent
    {
        if (!$this->passerelle->estActive() || '' === $secret) {
            throw new RejectWebhookException(404, 'Not found.');
        }

        $corps = $request->getContent();
        if (!$this->signatureValide((string) $request->headers->get('Stripe-Signature'), $corps, $secret)) {
            throw new RejectWebhookException(406, 'Rejected.');
        }

        try {
            $evenement = json_decode($corps, true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RejectWebhookException(406, 'Rejected.');
        }

        $id = \is_array($evenement) ? ($evenement['id'] ?? null) : null;
        $type = \is_array($evenement) ? ($evenement['type'] ?? null) : null;
        $objet = \is_array($evenement) && \is_array($evenement['data'] ?? null) ? ($evenement['data']['object'] ?? null) : null;

        if (!\is_array($evenement) || false !== ($evenement['livemode'] ?? null)
            || !\is_string($id) || 1 !== preg_match('/^evt_[A-Za-z0-9_]{1,250}\z/', $id)
            || !\is_string($type) || 1 !== preg_match('/^[a-z0-9_.]{1,100}\z/', $type)
            || !\is_array($objet)) {
            throw new RejectWebhookException(406, 'Rejected.');
        }

        return new RemoteEvent($type, $id, self::minimiser($objet));
    }

    /**
     * Vérifie l'en-tête `Stripe-Signature`. Retourne faux pour un en-tête absent, mal formé, sans `v1` valide, hors
     * tolérance ou ne correspondant pas au corps.
     */
    private function signatureValide(string $entete, string $corps, #[\SensitiveParameter] string $secret): bool
    {
        $horodatage = null;
        $signatures = [];
        foreach (explode(',', $entete) as $element) {
            [$cle, $valeur] = array_pad(explode('=', trim($element), 2), 2, '');
            if ('t' === $cle && 1 === preg_match('/^\d{1,12}\z/', $valeur)) {
                $horodatage = (int) $valeur;
            } elseif ('v1' === $cle && 1 === preg_match('/^[0-9a-f]{64}\z/', $valeur)) {
                $signatures[] = $valeur;
            }
        }

        if (null === $horodatage || [] === $signatures
            || abs($this->clock->now()->getTimestamp() - $horodatage) > self::TOLERANCE_EN_SECONDES) {
            return false;
        }

        $attendue = hash_hmac('sha256', $horodatage.'.'.$corps, $secret);
        $valide = false;
        foreach ($signatures as $signature) {
            $valide = hash_equals($attendue, $signature) || $valide; // Pas de court-circuit : même temps quel que soit le rang.
        }

        return $valide;
    }

    /**
     * Garde de l'objet Stripe (session, PaymentIntent ou remboursement) les seuls champs utiles, validés un à un :
     * `objet` (`cs_…`, `pi_…`, `re_…`), `payment_intent`, `commande`, `montant` (entier), `devise`, `statut`.
     *
     * @param array<mixed> $objet
     *
     * @return array<string, int|string|null>
     */
    private static function minimiser(array $objet): array
    {
        $metadonnees = \is_array($objet['metadata'] ?? null) ? $objet['metadata'] : [];
        $montant = $objet['amount_total'] ?? $objet['amount'] ?? null;

        return [
            'objet' => self::identifiant($objet['id'] ?? null, '/^(?:cs|pi|re|pyr)_[A-Za-z0-9_]{1,250}\z/'),
            'payment_intent' => self::identifiant($objet['payment_intent'] ?? null, '/^pi_[A-Za-z0-9_]{1,250}\z/'),
            'commande' => self::identifiant($metadonnees['commande'] ?? null, '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/'),
            'montant' => \is_int($montant) ? $montant : null,
            'devise' => self::identifiant($objet['currency'] ?? null, '/^[a-z]{3}\z/'),
            'statut' => self::identifiant($objet['status'] ?? null, '/^[a-z_]{1,40}\z/'),
        ];
    }

    private static function identifiant(mixed $valeur, string $format): ?string
    {
        return \is_string($valeur) && 1 === preg_match($format, $valeur) ? $valeur : null;
    }
}
