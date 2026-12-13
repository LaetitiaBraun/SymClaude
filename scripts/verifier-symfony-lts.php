#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Garde-fou : tous les composants Symfony « versionnés avec le framework » du composer.lock doivent être en 7.4.x
 * (LTS). Dependabot lance Composer sans Flex, qui seul applique `extra.symfony.require` aux paquets transitifs :
 * une mise à jour automatique peut donc tirer des composants 8.x à côté de framework-bundle 7.4.
 *
 * Il vérifie aussi que chacun de ces paquets a son entrée `conflict` (`>=8.0`) dans composer.json : Composer applique
 * `conflict` même sans Flex, ce qui empêche Dependabot de résoudre des composants 8.x ; un nouveau composant
 * transitif doit donc y être ajouté.
 *
 * Usage : php scripts/verifier-symfony-lts.php [chemin/vers/composer.lock]   (code de sortie 1 en cas d'écart)
 * Réalignement : docs/devops/github-actions.md, section « Symfony 7.4 LTS ».
 */

const BRANCHE_ATTENDUE = '7.4.';

/** Paquets `symfony/*` à numérotation propre (liste explicite, le reste du préfixe est contrôlé). */
const EXCEPTIONS_EXACTES = [
    'symfony/flex',                  // 2.x
    'symfony/maker-bundle',          // 1.x
    'symfony/monolog-bundle',        // 4.x
    'symfony/stimulus-bundle',       // 3.x (Symfony UX)
    'symfony/webpack-encore-bundle', // 2.x
];

/** Préfixes et suffixes à numérotation propre. */
const EXCEPTIONS_MOTIFS = [
    '#^symfony/[a-z-]+-contracts$#', // contracts : 3.x
    '#^symfony/polyfill-#',          // polyfills : 1.x
    '#^symfony/ux-#',                // Symfony UX : 3.x
];

$fichier = $argv[1] ?? __DIR__.'/../composer.lock';
$lock = json_decode((string) file_get_contents($fichier), true, 512, \JSON_THROW_ON_ERROR);

$composerJson = json_decode((string) file_get_contents(dirname($fichier).'/composer.json'), true, 512, \JSON_THROW_ON_ERROR);
$conflits = $composerJson['conflict'] ?? [];

$ecarts = [];
$sansConflit = [];
foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $paquet) {
    $nom = $paquet['name'];
    if (!str_starts_with($nom, 'symfony/') || in_array($nom, EXCEPTIONS_EXACTES, true)) {
        continue;
    }
    foreach (EXCEPTIONS_MOTIFS as $motif) {
        if (1 === preg_match($motif, $nom)) {
            continue 2;
        }
    }
    if (!str_starts_with(ltrim($paquet['version'], 'v'), BRANCHE_ATTENDUE)) {
        $ecarts[] = sprintf('  %s %s', $nom, $paquet['version']);
    }
    if ('>=8.0' !== ($conflits[$nom] ?? null)) {
        $sansConflit[] = sprintf('  "%s": ">=8.0"', $nom);
    }
}

if ([] !== $ecarts) {
    fwrite(\STDERR, "Composants Symfony hors de la branche 7.4 LTS :\n".implode("\n", $ecarts)."\n");
    fwrite(\STDERR, "Réaligner : composer update <paquets> --with-dependencies (Flex actif), voir docs/devops/github-actions.md.\n");
    exit(1);
}

if ([] !== $sansConflit) {
    fwrite(\STDERR, "Entrées manquantes dans la section `conflict` de composer.json :\n".implode("\n", $sansConflit)."\n");
    exit(1);
}

echo "Composants Symfony alignés sur la branche 7.4 LTS.\n";
