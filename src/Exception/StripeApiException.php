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

    /**
     * Vrai quand l'issue de l'écriture est inconnue : l'opération a pu aboutir chez Stripe (réseau ou délai : 0,
     * 429, 5xx, ou réponse 2xx illisible : 200). Faux pour un refus certain (4xx).
     */
    public function estIncertaine(): bool
    {
        return 0 === $this->statutHttp || 200 === $this->statutHttp || 429 === $this->statutHttp || $this->statutHttp >= 500;
    }
}
