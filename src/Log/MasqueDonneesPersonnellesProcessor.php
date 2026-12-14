<?php

declare(strict_types=1);

namespace App\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;

/**
 * Retire les données personnelles des journaux, y compris ceux du framework (audit court de l'étape 16, M2) :
 * le message d'une exception ou d'une erreur de sécurité peut contenir l'adresse email d'une cliente.
 *
 * Pour tout enregistrement (message, contexte, données `extra`, récursivement) :
 * - tout `Throwable` du contexte est remplacé par sa seule classe ;
 * - la valeur des clés `error`, `username`, `user`, `token`, `email` est masquée (un identifiant UUID de compte,
 *   que l'application journalise volontairement dans `user`, est conservé) ;
 * - toute adresse email reconnaissable dans un texte devient `[email masqué]`.
 *
 * Priorité élevée : s'exécute avant `PsrLogMessageProcessor`, qui injecte les espaces réservés `{…}` dans le
 * message ; l'adresse ne peut donc pas être réinjectée après coup.
 */
#[AsMonologProcessor(priority: 100)]
final class MasqueDonneesPersonnellesProcessor
{
    public const MASQUE = '[masqué]';
    public const MASQUE_EMAIL = '[email masqué]';

    private const CLES_MASQUEES = ['error', 'username', 'user', 'token', 'email'];
    private const EMAIL = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/';
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->masquerTexte($record->message),
            context: $this->masquerTableau($record->context),
            extra: $this->masquerTableau($record->extra),
        );
    }

    private function masquerTexte(string $texte): string
    {
        return preg_replace(self::EMAIL, self::MASQUE_EMAIL, $texte) ?? $texte;
    }

    /**
     * @param array<array-key, mixed> $donnees
     *
     * @return array<array-key, mixed>
     */
    private function masquerTableau(array $donnees): array
    {
        foreach ($donnees as $cle => $valeur) {
            if ($valeur instanceof \Throwable) {
                $donnees[$cle] = $valeur::class;
            } elseif (\is_string($cle) && null !== $valeur && \in_array(strtolower($cle), self::CLES_MASQUEES, true) && !$this->estIdentifiant($valeur)) {
                $donnees[$cle] = self::MASQUE;
            } elseif (\is_string($valeur)) {
                $donnees[$cle] = $this->masquerTexte($valeur);
            } elseif (\is_array($valeur)) {
                $donnees[$cle] = $this->masquerTableau($valeur);
            }
        }

        return $donnees;
    }

    private function estIdentifiant(mixed $valeur): bool
    {
        return \is_string($valeur) && 1 === preg_match(self::UUID, $valeur);
    }
}
