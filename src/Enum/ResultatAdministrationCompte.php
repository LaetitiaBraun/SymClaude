<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Issue d'une action d'administration sur un compte (ADR 0007, § 6).
 */
enum ResultatAdministrationCompte: string
{
    case Effectue = 'effectue';
    case DejaDansCetEtat = 'deja_dans_cet_etat';
    case EmailNonVerifie = 'email_non_verifie';
    case AutoRetrogradation = 'auto_retrogradation';
    case DernierAdministrateur = 'dernier_administrateur';

    public function estUnSucces(): bool
    {
        return self::Effectue === $this;
    }

    /**
     * Message français destiné à l'administrateur.
     */
    public function message(): string
    {
        return match ($this) {
            self::Effectue => 'Modification effectuée.',
            self::DejaDansCetEtat => 'Le compte était déjà dans cet état.',
            self::EmailNonVerifie => "Le rôle administrateur n'est accordé qu'à un compte dont l'email est vérifié.",
            self::AutoRetrogradation => 'Vous ne pouvez pas retirer votre propre rôle administrateur.',
            self::DernierAdministrateur => 'Impossible : il doit rester au moins un administrateur.',
        };
    }
}
