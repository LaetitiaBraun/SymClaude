# Identifiants de démo stables (correction d'une 404 sur un lien périmé)

- **Date** : 2026-12-02 15:51
- **Branche** : feature/07/commande

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Diagnostic de la « grosse erreur » signalée par l'utilisatrice (journal `var/log/dev.log`, liens du catalogue, base de dev), cahier des charges, lecture du résultat PHPUnit final, fiche, mémoire |
| testeur | sonnet | `IdentifiantDeDemo` (UUIDv7 déterministes), identifiants forcés dans `AppStory`, tests, double rechargement en dev : OK (244 tests) |
| verificateur | haiku | Lints, entités intactes, base de dev, HTTP : OK. PHPUnit encore en cours à la fin de sa mission ; la session principale a lu le résultat final : **OK** |

**Échecs et reprises :** `verificateur` a rendu un verdict non tranché, car la suite (3 min 52) était encore en cours. La session principale a lu la sortie finale : `OK (244 tests, 960 assertions)`, code de sortie 0. Plus aucun processus ne tourne.

## Diagnostic

L'erreur était une **404 sur `/piano/01a236ba-56ea-…`**, affichée en dev par la page d'exception Symfony (« object not found … findActiveById(id) returned null »). Pendant l'étape 9, `testeur` avait rechargé la démo (`doctrine:fixtures:load -n`), ce qui recréait tous les produits avec de **nouveaux UUIDv7 aléatoires**. L'onglet ou le favori de l'utilisatrice pointait donc vers un piano qui n'existait plus. Le site lui-même ne contenait plus ce lien. Le comportement de l'application était correct (404) : ce n'était pas un bug du code.

## Fichier(s) modifié(s)

- `src/DataFixtures/IdentifiantDeDemo.php` — créé
- `src/Story/AppStory.php` — modifié
- `tests/Unit/DataFixtures/IdentifiantDeDemoTest.php` — créé
- `tests/Integration/AppStoryTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_15-51_Identifiants-de-demo-stables.md` — créé

## Résumé des changements

- **`IdentifiantDeDemo::uuidV7(string $cle, int $rang)`** (dev et test uniquement) : UUIDv7 valide et déterministe.
  - L'horodatage vaut 2026-01-01 plus une seconde par rang, ce qui conserve l'ordre de création et le tri de l'historique par `id` décroissant.
  - La partie aléatoire est dérivée d'un SHA-256 de la clé.
- **`AppStory`** force l'identifiant avec `Zenstruck\Foundry\force()` pour les 12 pianos (clé : le nom) et pour les 4 commandes de client1. Les entités, les factories et les ADR ne changent pas : les identifiants restent aléatoires dans l'application réelle et dans les autres tests.
- Les adresses `/piano/{uuid}` et `/compte/commandes/{uuid}` de la démo ne changent donc plus d'un rechargement à l'autre. Par exemple, Atelier Kerlouan K155 a l'adresse `/piano/019b76da-abe8-7c4f-9c47-f8c0268d2d98`.

## Raison

Signalement de l'utilisatrice (« une grosse erreur »). Il faut éviter qu'un lien vers la démo devienne une 404 à chaque rechargement des fixtures.

## Vérification

- `verificateur` :
  - lints container, Twig et YAML : OK ;
  - aucune entité modifiée (pas de `setId` ni de paramètre `id`) ;
  - `IdentifiantDeDemo` en `strict_types` et `final` ;
  - base de dev : 12 produits et 4 commandes, avec l'UUID attendu pour K155 ;
  - `/piano/019b76da-abe8-…` répond 200.
- PHPUnit, sortie finale lue par la session principale : **OK (244 tests, 960 assertions)**.
- `testeur` a rechargé deux fois la démo de dev : les 12 UUID sont identiques.

## Mémoire

`.claude/MEMORY.md` :
- « Décisions » : identifiants de démo stables ;
- « Point de reprise » : nombre de tests mis à jour.

## Message de commit proposé

```
feat: identifiants UUIDv7 stables pour les produits et commandes de démo (IdentifiantDeDemo, force() Foundry)
```
