<?php

declare(strict_types=1);

// Configuration de PHP-CS-Fixer ; lancer avec « composer cs » (contrôle) ou « composer cs-fix » (correction).
// config/reference.php (régénéré par Symfony) et config/bundles.php sont exclus (CLAUDE.md, § 2.2).

$finder = (new PhpCsFixer\Finder())
    ->in([
        __DIR__.'/src',
        __DIR__.'/tests',
        __DIR__.'/config',
        __DIR__.'/migrations',
    ])
    ->notPath([
        'reference.php',
        'bundles.php',
    ])
;

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
        'strict_param' => true,
        // Les PHPDoc en français du projet sont conservés tels quels.
        'phpdoc_to_comment' => false,
        // Les descriptions de tags (« @internal Réservée à… ») gardent leur majuscule et leur point final.
        'phpdoc_annotation_without_dot' => false,
        // Certains tests du projet ont des noms en snake_case, lisibles en français : on les conserve.
        'php_unit_method_casing' => false,
        // Style existant : « 'test' !== $env » (constante à gauche).
        'yoda_style' => true,
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__.'/var/.php-cs-fixer.cache')
;
