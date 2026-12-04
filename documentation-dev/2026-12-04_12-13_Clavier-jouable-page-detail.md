# Clavier jouable sur la page détail d'un piano

- **Date** : 2026-12-04 12:13
- **Branche** : feature/12/qualité-sécurité

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | cadrage (correspondance des touches par position physique, activation explicite, son indépendant du bouton d'en-tête), rédaction de la fiche |
| dev-symfony | sonnet | refactor de `piano.js` (`jouerNote`), contrôleur `clavier`, partiel Twig, CSS, test fonctionnel ; tests ciblés (17) OK, lint Twig / conteneur, `importmap:audit` OK, page et JS servis (200) |
| verificateur | haiku | lint conteneur / Twig (35) / YAML (34) OK, `importmap:audit` OK, suite complète 516 tests, 3000 assertions OK (5 min 38 s) |
| session principale | opus | ajustement demandé après essai (« J'adore ») : plus de son au survol de l'image sur la page détail ; assertion ajoutée au test fonctionnel |
| verificateur | haiku | lints OK, suite complète 516 tests, 3001 assertions OK (5 min 33 s) |
| dev-symfony | sonnet | clavier virtuel élargi à 4 octaves (Do 2 à Do 6, 49 touches générées en Twig, `data-note` MIDI, `aria-label` fixes), zone jouable au clavier d'ordinateur déplaçable (W/X, octaves 2 à 5) et mise en valeur, défilement horizontal ; test fonctionnel mis à jour, 17 tests OK |
| verificateur | haiku | lints OK, `importmap:audit` OK, suite complète 516 tests, 3006 assertions OK (6 min 22 s) |
| session principale | opus | choix de disposition soumis à l'utilisatrice : « Maj = dièse » retenu (contre deux mini-pianos) |
| dev-symfony | sonnet | 49 touches reliées au clavier d'ordinateur (blanches sur 1…0, A…P, Q…L ; Maj = noire au-dessus), suppression de la zone et de W/X, libellés, aide, défilement automatique ; test mis à jour, 17 tests OK |
| verificateur | haiku | lints OK, `importmap:audit` OK, suite complète 516 tests, 3012 assertions OK (6 min 21 s) |
| session principale | opus | signalement de l'utilisatrice (« des touches ne font pas de son ») : quatre cas confirmés (graves, clavier mais pas souris, Maj + Mi/Si, au hasard / après un moment) |
| debogueur | opus | causes : graves pauvres en harmoniques, pavé numérique non relié, Maj + Mi/Si/Do 6 muet, touche ou pédale bloquée après un `keyup` perdu, plafond de polyphonie mal compté, compresseur trop actif, charge audio ; correctifs dans `piano.js`, `clavier_controller.js`, `_clavier.html.twig` ; tests ciblés OK |
| session principale | opus | assertions ajoutées sur le texte d'aide (pavé numérique, « s'il y en a une ») ; 17 tests OK |
| verificateur | haiku | lints OK, `importmap:audit` OK, suite complète 516 tests, 3016 assertions OK (6 min 22 s) |

**Échecs et reprises** : touches muettes signalées par l'utilisatrice après la liaison des 49 touches au clavier d'ordinateur, corrigées par `debogueur` (voir « Correctif des touches muettes »).

## Fichier(s) modifié(s)

- `assets/audio/piano.js` — modifié
- `assets/controllers/clavier_controller.js` — créé
- `assets/controllers/piano_son_controller.js` — modifié
- `templates/catalogue/_clavier.html.twig` — créé
- `templates/catalogue/detail.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Functional/CatalogueControllerTest.php` — modifié

## Résumé des changements

- **Section « Jouer de ce piano »** sous l'image de la page détail : bouton « Activer le clavier » (`aria-pressed`), aide avec `<kbd>`, clavier dessiné d'une octave et demie (d'abord 11 blanches et 7 noires, puis 4 octaves (voir plus bas), `button` avec `aria-label` « Do 4 », « Do dièse 4 »…), indicateur d'octave en `aria-live`, témoin de pédale.
- **Clavier d'ordinateur**, par position physique (`KeyboardEvent.code`, donc AZERTY comme QWERTY) : rangée du milieu pour les blanches, rangée du haut pour les noires, `KeyZ`/`KeyX` (W/X en AZERTY) pour l'octave (2 à 6, défaut 4), Espace pour la pédale de sustain, Échap pour désactiver. Les touches ne sont capturées qu'avec le clavier activé ; `repeat`, Ctrl/Alt/Meta et champs de saisie ignorés ; toutes les notes sont relâchées à la désactivation, à la perte de focus de la fenêtre, quand l'onglet passe en arrière-plan et au `disconnect()` (Turbo). Lettres affichées selon `navigator.keyboard.getLayoutMap`, sinon AZERTY.
- **Souris et toucher** : clic, toucher et glisser sur les touches, même clavier désactivé.
- **Synthèse** : `jouerNote(frequence, longueurCm)` → `relacher()` (étouffoir en 0,3 s), même timbre que l'arpège (fonctions communes `profil()` et `creerCorde()`), dépendant de la longueur du piano ; polyphonie plafonnée à 24 voix ; indépendante du bouton son de l'en-tête (l'activation du clavier vaut consentement). Le son de survol est suspendu pendant que le clavier est activé (`data-clavier-actif` sur `<html>`).
- **Clavier élargi** (demande de l'utilisatrice) : 4 octaves, de Do 2 à Do 6 (29 blanches, 20 noires). La zone jouable au clavier d'ordinateur (une octave et demie) part du Do de l'octave courante, est soulignée (`is-zone`) et seule à porter les lettres ; W/X la déplacent (octaves 2 à 5, tronquée après Do 6) et le clavier défile pour la garder visible (`scrollLeft`, instantané si `prefers-reduced-motion`). Sur écran étroit, défilement horizontal plutôt que réduction (blanches d'au moins 28 px). Au toucher, `touch-action: pan-x` : un balayage au doigt fait défiler le clavier (pas de glissando au doigt, choix confirmé par l'utilisatrice) ; glissando à la souris.
- **Toutes les touches au clavier d'ordinateur** (demande de l'utilisatrice, disposition « Maj = dièse » choisie par elle) : les 29 blanches sur `Digit1…Digit0`, `KeyQ…KeyP`, `KeyA…KeyL` (1 à 0, A à P, Q à L en AZERTY) ; Maj + touche = la noire au-dessus (rien pour Mi, Si et Do 6). Notes suivies par `code` (relâchement correct même si Maj est relâchée avant). La zone jouable, W/X et l'indicateur d'octave décrits plus haut sont **supprimés**. Libellés : chiffre pour la rangée des chiffres, sinon `getLayoutMap` ou AZERTY ; « ⇧ » + lettre sur les noires, `title` du type « Do dièse 4 — Maj + T ». Le clavier défile jusqu'à une note jouée hors de la partie visible.
- **Correctif des touches muettes** (`debogueur`) : graves enrichis (jusqu'à 5 partiels de plus, décroissance plus douce, fondamentale atténuée, filtre ouvert à 1200 Hz au moins) et niveau compensé par registre (×1,5 au Do 2, ×0,85 au Do 6) ; synthèse allégée (désaccord sur les 2 premiers partiels seulement, une enveloppe par partiel, déconnexion à la fin, 4 partiels au-dessus de 600 Hz) ; polyphonie 16, notes relâchées retirées du décompte ; compresseur en simple garde-fou (seuil −16 dB, genou 8 dB) ; `debloquer()` relance le contexte dans tout état autre que `running` ; pavé numérique (`Numpad0…9`) relié comme la rangée des chiffres ; `keydown` non répété sur une touche déjà tenue = `keyup` perdu → la note est rejouée ; Maj + Mi, Si ou Do 6 joue la touche blanche ; la pédale se relève toujours au relâchement d'Espace ; aide mise à jour.
- **Ajustement après essai** : l'image de la page détail ne joue plus de son au survol (choix de l'utilisatrice : sur la fiche, on joue au clavier) ; le survol reste actif sur les cartes du catalogue. Le test fonctionnel vérifie l'absence du contrôleur `piano-son` sur la page détail.

## Raison

Demande de l'utilisatrice : pouvoir jouer du piano affiché avec le clavier de l'ordinateur sur la page détail.

## Vérification

`verificateur` : **OK** (dernier passage, après le correctif des touches muettes : 516 tests, 3016 assertions). Correctif validé à l'écoute par l'utilisatrice (« les graves s'entendent maintenant, tout marche »). Le JavaScript n'a pas de test automatisé (pas de Node.js) ; essayé dans le navigateur par l'utilisatrice (« J'adore »). Points à valider : niveau sonore (`NIVEAU_NOTE = 0.05`) et durée de résonance, comportement d'Espace quand le bouton d'activation a le focus. Les touches noires sont placées par un attribut `style` (`--pos`) : à prévoir dans la future CSP (point ouvert M2).

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, décision « Son des pianos » et point ouvert CSP.

## Message de commit proposé

À committer avec le son au survol (`2026-12-04_11-53_Son-des-pianos-au-survol.md`), dont le module audio a changé depuis :

```
feat: son des pianos (accord égrené au survol, bouton son coupé par défaut, clavier jouable de 4 octaves sur la page détail, entièrement relié au clavier d'ordinateur, à la souris ou au toucher)
```
