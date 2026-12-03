# Étape 9 : commande et workflow `order_process`

- **Date** : 2026-12-02 15:34
- **Branche** : feature/07/commande

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Questions à l'utilisatrice (branche, 4 choix produit), relecture de `CheckoutService` et `CheckoutController`, coordination, arrêt d'une boucle de surveillance résiduelle, `PLAN.md`, mémoire, fiche |
| architecte | opus | Conception : ADR 0006 (workflow, passage de commande, concurrence, Voter, routes, démo, tests), puis passage de l'ADR en « acceptée » avec les choix de l'utilisatrice et mise à jour de la mémoire : OK |
| dev-symfony | sonnet | Points 1 à 16 de l'ADR : workflow, `CheckoutService`, empreinte du panier, Voter, contrôleurs, gabarits, Vich : OK (136 tests toujours verts, aucune migration) |
| testeur | sonnet | `OrderFactory`, 4 commandes de démo dans `AppStory`, 101 tests (unitaires, workflow, architecture, intégration, fonctionnels) : OK (237 tests) |
| verificateur | haiku | Vérification finale : **OK** |
| redacteur-docs | haiku | Mise à jour de `docs/architecture/overview.md` |

**Échecs et reprises :**
- Le premier test de définition du workflow de `testeur` échouait : `refund` compte 2 arcs, et le service est enveloppé par `TraceableWorkflow` en test. Le test a été corrigé, sans bug de production.
- `dev-symfony` n'avait pas pu confirmer par un test le 404 sur la commande d'autrui. `testeur` l'a confirmé, admin compris.
- La suite dure maintenant environ 3 min 45, et l'outil Bash bascule les longues commandes en arrière-plan. `verificateur` a laissé une boucle de surveillance (`until … sleep`) côté Windows ; la session principale l'a arrêtée. Elle n'avait aucun effet sur le projet.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0006-commande-et-workflow-order-process.md` — créé
- `docs/architecture/database-schema.md`, `docs/architecture/overview.md` — modifiés
- `config/packages/workflow.yaml`, `config/packages/security.yaml`, `config/packages/vich_uploader.yaml` — modifiés
- `src/Workflow/OrderTransition.php` — créé
- `src/Enum/OrderStatus.php` — modifié (`label()`)
- `src/EventSubscriber/OrderCheckoutGuardSubscriber.php` — créé
- `src/Exception/CommandeException.php` — créé
- `src/Service/CartService.php` — modifié (`getEmpreinte()`)
- `src/Service/CheckoutService.php` — créé
- `src/Repository/OrderRepository.php` — modifié
- `src/Security/Voter/OrderVoter.php` — créé
- `src/Dto/ValidationCommandeData.php`, `src/Dto/HistoriqueCommandesQuery.php` — créés
- `src/Controller/CheckoutController.php`, `src/Controller/AccountOrderController.php` — créés
- `src/Controller/AccountController.php` — modifié
- `src/Factory/OrderFactory.php` — créé
- `src/Story/AppStory.php` — modifié (commandes de démo)
- `templates/commande/recapitulatif.html.twig`, `templates/account/commandes.html.twig`, `templates/account/commande.html.twig`, `templates/account/_orders_table.html.twig` — créés
- `templates/account/index.html.twig`, `templates/catalogue/_image.html.twig`, `templates/components/CartLiveComponent.html.twig` — modifiés
- `assets/styles/app.css` — modifié
- `tests/Unit/Enum/OrderStatusTest.php`, `tests/Unit/Security/OrderVoterTest.php`, `tests/Unit/Service/CartServiceEmpreinteTest.php` — créés
- `tests/Integration/Workflow/DefinitionOrderProcessTest.php`, `tests/Integration/Workflow/TransitionsOrderProcessTest.php`, `tests/Integration/Service/CheckoutServiceTest.php` — créés
- `tests/Integration/AppStoryTest.php` — modifié
- `tests/Architecture/RegleCommandeTest.php` — créé
- `tests/Functional/Commande/AidePanier.php`, `PassageDeCommandeTest.php`, `HistoriqueEtDetailDesCommandesTest.php` — créés
- `PLAN.md`, `.claude/MEMORY.md` — modifiés
- `documentation-dev/2026-12-02_15-34_Etape-9-commande-et-workflow.md` — créé

## Résumé des changements

- **Choix de l'utilisatrice** (toutes les recommandations de l'ADR 0006) :
  - stock décrémenté au paiement (étape 10), sans réservation ;
  - une adresse email non confirmée bloque la commande ;
  - expiration des commandes en attente reportée ;
  - commandes de démo dès maintenant ;
  - `refund` depuis `paid` et `shipped` ;
  - images conservées par Vich ;
  - la référence d'une commande est son UUID.
- **Workflow :** `state_machine` `order_process`, avec les places de l'enum `OrderStatus` et les transitions `checkout`, `pay`, `ship`, `cancel`, `refund`. Une garde empêche de valider une commande vide. Le statut ne change que par `$workflow->apply()`.
- **Passage de commande** (`CheckoutService`) :
  - contrôles hors transaction : adresse confirmée, panier non vide, empreinte du panier identique à celle du récapitulatif, plafond du total ;
  - puis, dans une transaction : création de l'`Order`, snapshot des lignes et transition `checkout` ;
  - le panier est vidé après le commit ;
  - le stock n'est pas modifié.
- **Parcours :**
  - `/commande` (récapitulatif, réservé à ROLE_USER) ;
  - validation en POST avec CSRF et redirection 303 vers le détail ; la double soumission ne crée pas de seconde commande ;
  - historique paginé (`/compte/commandes`) et détail affiché depuis le snapshot ;
  - les 5 dernières commandes dans « Mon compte » ;
  - lien « Commander » dans le panier.
- **Sécurité :** `OrderVoter` ; la commande d'autrui répond 404, administration comprise.
- **Démo :** client1 a 4 commandes (expédiée, payée, annulée, en attente de paiement), créées par le workflow ; client2 n'en a aucune.
- **Point d'accroche pour l'étape 10 :** la redirection après validation, et le bloc « paiement à venir » de la page détail.

## Raison

Étape 9 de `PLAN.md` : transformer le panier en commande selon CLAUDE.md §4.1 (snapshot) et §4.3 (workflow), en préparant le paiement factice de l'étape 10.

## Vérification

`verificateur` : **OK**.
- PHPUnit : 237 tests et 918 assertions, sans deprecation.
- Lints container, Twig (24 fichiers) et YAML : OK.
- `schema:validate` : OK en dev et en test, aucune migration.
- `workflow:dump` conforme ; les 4 routes sont présentes.
- Base de dev : 12 produits et 4 commandes dans les 4 états.
- HTTP : `/commande` et `/compte/commandes` sans session redirigent vers la connexion ; `/panier` répond 200.
- Aucun `setStatus` ni `setMarking` direct, aucun `float`, `strict_types` partout, Vich `delete_on_*: false`.

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » et « À faire » mis à jour par la session principale, avec la nouvelle durée de la suite ;
- « Décisions » et « Points ouverts » mis à jour par `architecte` : ADR 0006 acceptée, point sur les images retiré, expiration ajoutée.

## Message de commit proposé

```
feat: commande et workflow order_process (CheckoutService, voter, historique, détail depuis le snapshot, Vich sans suppression d'images, ADR 0006)
```

```
test: commandes de démo (OrderFactory, AppStory) et tests du workflow order_process, de CheckoutService, des pages commande et de l'historique
```
