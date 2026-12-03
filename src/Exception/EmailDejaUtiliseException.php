<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Une inscription concurrente a déjà pris l'adresse email (contrainte d'unicité violée au flush).
 */
final class EmailDejaUtiliseException extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Cette adresse email est déjà utilisée.', 0, $previous);
    }
}
