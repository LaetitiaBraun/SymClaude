<?php

declare(strict_types=1);

namespace App\Csp;

/**
 * Réduit un rapport de violation CSP aux seuls champs utiles à la journalisation (ADR 0008, § 7).
 *
 * Jamais conservés : l'extrait de code (`script-sample`), la chaîne de requête et le fragment des URL
 * (ils peuvent contenir des jetons de réinitialisation ou de vérification), l'IP.
 * Accepte les deux formats : `{"csp-report": {...}}` (report-uri) et `[{"type": "csp-violation", "body": {...}}]` (report-to).
 */
final class AssainisseurRapportCsp
{
    public const LONGUEUR_MAX = 255;

    /**
     * @return array<string, string|int>|null null si le contenu ne ressemble pas à un rapport CSP
     */
    public function assainir(mixed $contenu): ?array
    {
        $corps = $this->extraireCorps($contenu);
        if (null === $corps) {
            return null;
        }

        $resultat = [];
        $this->ajouter($resultat, 'document', $this->reduireAuChemin($this->texte($corps, 'document-uri', 'documentURL', 'documentURI')));
        $this->ajouter($resultat, 'directive', $this->tronquer($this->texte($corps, 'effective-directive', 'effectiveDirective')));
        $this->ajouter($resultat, 'directive_violee', $this->tronquer($this->texte($corps, 'violated-directive', 'violatedDirective')));
        $this->ajouter($resultat, 'ressource_bloquee', $this->reduireRessource($this->texte($corps, 'blocked-uri', 'blockedURL', 'blockedURI')));
        $this->ajouter($resultat, 'fichier_source', $this->reduireAuChemin($this->texte($corps, 'source-file', 'sourceFile')));

        $ligne = $corps['line-number'] ?? $corps['lineNumber'] ?? null;
        if (\is_int($ligne) && $ligne >= 0) {
            $resultat['ligne'] = $ligne;
        }

        return [] === $resultat ? null : $resultat;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extraireCorps(mixed $contenu): ?array
    {
        if (!\is_array($contenu)) {
            return null;
        }
        if (isset($contenu['csp-report']) && \is_array($contenu['csp-report'])) {
            return $contenu['csp-report'];
        }
        // Format Reporting API : liste de rapports, on ne retient que le premier de type csp-violation.
        foreach ($contenu as $rapport) {
            if (\is_array($rapport) && 'csp-violation' === ($rapport['type'] ?? null) && \is_array($rapport['body'] ?? null)) {
                return $rapport['body'];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $corps
     */
    private function texte(array $corps, string ...$cles): string
    {
        foreach ($cles as $cle) {
            if (isset($corps[$cle]) && \is_string($corps[$cle])) {
                return $corps[$cle];
            }
        }

        return '';
    }

    /**
     * @param array<string, string|int> $resultat
     */
    private function ajouter(array &$resultat, string $cle, string $valeur): void
    {
        if ('' !== $valeur) {
            $resultat[$cle] = $valeur;
        }
    }

    /** URL réduite à son chemin (sans schéma, hôte, requête ni fragment). */
    private function reduireAuChemin(string $url): string
    {
        if ('' === $url) {
            return '';
        }
        $chemin = parse_url($url, \PHP_URL_PATH);

        return $this->tronquer(\is_string($chemin) && '' !== $chemin ? $chemin : '/');
    }

    /** `blocked-uri` : mot-clé (`inline`, `eval`, `data`…) conservé, URL réduite à son origine. */
    private function reduireRessource(string $ressource): string
    {
        if ('' === $ressource) {
            return '';
        }
        if (\in_array($ressource, ['inline', 'eval', 'data', 'blob', 'self', 'wasm-eval'], true)) {
            return $ressource;
        }
        if (str_starts_with($ressource, 'data:')) {
            return 'data';
        }
        if (str_starts_with($ressource, 'blob:')) {
            return 'blob';
        }
        $parties = parse_url($ressource);
        if (false === $parties || !isset($parties['scheme'])) {
            return $this->reduireAuChemin($ressource);
        }
        $origine = $parties['scheme'].'://'.($parties['host'] ?? '').(isset($parties['port']) ? ':'.$parties['port'] : '');

        return $this->tronquer($origine);
    }

    private function tronquer(string $valeur): string
    {
        // Caractères de contrôle retirés (pas d'injection de lignes dans le journal).
        $valeur = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $valeur);

        return mb_substr($valeur, 0, self::LONGUEUR_MAX);
    }
}
