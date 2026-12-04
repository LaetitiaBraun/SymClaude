<?php

declare(strict_types=1);

namespace App\Dto\Admin;

/**
 * Corps POST d'une action d'administration : jeton CSRF à état seul (ADR 0007, § 2).
 * Aucune contrainte de validation : un jeton vide est refusé par jetonValide(), comme un jeton faux.
 */
readonly class ActionAdminData
{
    public function __construct(
        public string $_token = '',
    ) {
    }
}
