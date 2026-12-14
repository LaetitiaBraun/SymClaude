<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Échec d'un appel à l'API Stripe : statut HTTP (0 si l'appel n'a pas abouti : réseau, délai) et code d'erreur
 * Stripe éventuel. Le message ne contient jamais le corps de la réponse.
 */
final class StripeApiException extends \RuntimeException
{
    public function __construct(
        public readonly int $statutHttp,
        public readonly ?string $codeStripe = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(\sprintf('Appel à l\'API Stripe en échec (statut %d).', $statutHttp), 0, $previous);
    }
}
