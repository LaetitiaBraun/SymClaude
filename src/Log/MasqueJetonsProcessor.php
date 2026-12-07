<?php

declare(strict_types=1);

namespace App\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;

/**
 * Masque les secrets à usage unique avant leur écriture dans les journaux (ADR 0009 § 9, report B3 de l'audit) :
 * jeton de réinitialisation de mot de passe (`/reinitialiser/{token}`), signature du lien de vérification
 * d'email (`signature=`, `token=`, `expires` n'est pas secret), jetons CSRF (`_token`, `_csrf_token`) et mots de passe.
 *
 * S'applique au message, au contexte et aux données `extra`, récursivement. Les exceptions placées dans le
 * contexte ne sont pas modifiées (leur message est celui du noyau).
 */
#[AsMonologProcessor]
final class MasqueJetonsProcessor
{
    public const MASQUE = '***';

    /** Noms de paramètres (URL, formulaire) et clés de contexte dont la valeur est toujours masquée. */
    private const NOMS_SECRETS = ['token', 'signature', '_token', '_csrf_token', '_password', 'password', 'plainpassword', 'plain_password', 'currentpassword'];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->masquerTexte($record->message),
            context: $this->masquerTableau($record->context),
            extra: $this->masquerTableau($record->extra),
        );
    }

    public function masquerTexte(string $texte): string
    {
        $pattern = implode('|', array_map(static fn (string $nom): string => preg_quote($nom, '#'), self::NOMS_SECRETS));

        // Paramètres de requête ou de formulaire : `?signature=abc&token=def` ; la valeur s'arrête au séparateur suivant.
        $texte = preg_replace('#(?<![A-Za-z0-9_])('.$pattern.')=([^&\s"\'<>\#]*)#i', '$1='.self::MASQUE, $texte) ?? $texte;

        // Jeton de réinitialisation dans le chemin : `/reinitialiser/{token}`.
        return preg_replace('#(/reinitialiser/)[^/?\s"\'<>\#]+#', '$1'.self::MASQUE, $texte) ?? $texte;
    }

    /**
     * @param array<array-key, mixed> $donnees
     *
     * @return array<array-key, mixed>
     */
    private function masquerTableau(array $donnees): array
    {
        foreach ($donnees as $cle => $valeur) {
            if (\is_string($cle) && null !== $valeur && \in_array(strtolower($cle), self::NOMS_SECRETS, true)) {
                $donnees[$cle] = self::MASQUE;
            } elseif (\is_string($valeur)) {
                $donnees[$cle] = $this->masquerTexte($valeur);
            } elseif (\is_array($valeur)) {
                $donnees[$cle] = $this->masquerTableau($valeur);
            }
        }

        return $donnees;
    }
}
