<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Création d'un compte administrateur refusée (adresse invalide ou déjà utilisée, mot de passe refusé).
 */
final class CreationAdministrateurException extends \RuntimeException
{
}
