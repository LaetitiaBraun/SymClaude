<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Une inscription concurrente a déjà pris l'adresse email (contrainte d'unicité violée au flush).
 */
final class EmailDejaUtiliseException extends \RuntimeException
{
    /** Message affichable (domaine `validators`, clé `email.utilisee`) ; `getMessage()` reste technique. */
    public readonly TranslatableMessage $affichable;

    public function __construct(?\Throwable $previous = null)
    {
        $this->affichable = new TranslatableMessage('email.utilisee', [], 'validators');
        parent::__construct('Cette adresse email est déjà utilisée.', 0, $previous);
    }
}
