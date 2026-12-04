# Étape 11 — Back-office EasyAdmin

- **Date** : 2026-12-04 10:32
- **Branche** : feature/11/back-office

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | Point d'état (copie WSL `~/SymClaude` plus avancée que la copie Windows), choix de l'utilisatrice, orchestration, relecture des services et du trait d'actions, mise à jour de l'ADR 0007 (acceptée), de la mémoire et du plan, rédaction de la fiche |
| architecte | opus | Conception et ADR 0007 (proposée) : accès, actions confirmées par jeton CSRF à état, stock `updatable: false` + ajustement atomique, remise en stock au remboursement, prix en euros sans float, comptes, images ; plan en 6 lots |
| devops | sonnet | Lot 0 : `upload_max_filesize` 5M, `post_max_size` 8M, nginx `client_max_body_size` 8m ; vérifié en CLI, php-fpm et `nginx -T` |
| dev-symfony | sonnet | Lot 1 : domaine et services (stock `updatable: false`, `StockAdjuster`, `AdministrationComptes`, `OrderRefundedSubscriber`, `PrixEnEurosType`, DTO, repositories) ; 3 tests existants adaptés ; 298/298 |
| admin-crud | haiku | Lot 2 : tableau de bord, CRUD pianos, catégories, commandes et comptes (lecture), contrôle d'accès ; test de fumée manuel |
| dev-symfony | sonnet | Lot 3 : 7 actions confirmées (ajuster le stock, expédier, rembourser, annuler, accorder/retirer admin, marquer vérifié), nombre de commandes d'un compte ; 298/298 |
| testeur | sonnet | Lot 4 : tests fonctionnels, d'intégration, unitaires et d'architecture du back-office ; aucun bug bloquant ; 494/494 |
| auditeur-securite | opus | Lot 5 : 0 critique, 0 élevé ; M1 (XSS par les flashes), M2 (accès `/admin` par le seul cookie « se souvenir de moi »), B1 (500 sur prix ou stock vides), B2 (email dans les journaux), B3 (tests manquants) |
| dev-symfony | sonnet | Correctifs M1, M2, B1, B2, B3 et jeton vide traité comme un jeton faux ; 502/502 |
| redacteur-docs | haiku | Lot 6 : `overview.md`, `database-schema.md`, `README.md`, `docker-setup.md` |
| verificateur | haiku | Lints, `doctrine:schema:validate`, base `app_test`, suite complète : OK |

**Échecs et reprises** :
- Le lot 2 n'avait pas pu afficher le flash de suppression refusée d'une catégorie : non reproduit au lot 3 (constat probablement fait sur la copie Windows périmée) ; un test le couvre désormais.
- Correctifs de l'audit renvoyés à `dev-symfony` avant vérification (M1, M2, B1, B2, B3).
- `dev-symfony` a fait un `git stash` / `git stash pop` inutile pendant les correctifs : contrôlé par la session principale, aucun fichier perdu, pile de stash vide.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0007-back-office.md` — créé
- `docker/php/conf.d/dev.ini` — modifié
- `docker/nginx/default.conf` — modifié
- `config/packages/security.yaml` — modifié
- `src/Entity/Product.php` — modifié
- `src/Entity/User.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Controller/Admin/ActionAdminTrait.php` — créé
- `src/Controller/Admin/CategoryCrudController.php` — créé
- `src/Controller/Admin/DashboardController.php` — créé
- `src/Controller/Admin/OrderCrudController.php` — créé
- `src/Controller/Admin/ProductCrudController.php` — créé
- `src/Controller/Admin/UserCrudController.php` — créé
- `src/Dto/Admin/ActionAdminData.php` — créé
- `src/Dto/Admin/AjustementStockData.php` — créé
- `src/Enum/ResultatAdministrationCompte.php` — créé
- `src/EventSubscriber/OrderRefundedSubscriber.php` — créé
- `src/Form/Admin/AjustementStockType.php` — créé
- `src/Form/DataTransformer/EurosEnCentimesTransformer.php` — créé
- `src/Form/Type/PrixEnEurosType.php` — créé
- `src/Service/Admin/AdministrationComptes.php` — créé
- `src/Service/Admin/ApercuRemboursement.php` — créé
- `src/Service/Admin/StockAdjuster.php` — créé
- `templates/admin/confirmation.html.twig` — créé
- `templates/admin/dashboard.html.twig` — créé
- `templates/admin/field/cliente.html.twig` — créé
- `templates/admin/field/lignes_commande.html.twig` — créé
- `templates/admin/field/prix.html.twig` — créé
- `templates/admin/field/statut.html.twig` — créé
- `templates/bundles/EasyAdminBundle/flash_messages.html.twig` — créé
- `tests/Architecture/RegleBackOfficeTest.php` — créé
- `tests/Functional/Admin/AccesAdministrationTest.php` — créé
- `tests/Functional/Admin/AideAdministration.php` — créé
- `tests/Functional/Admin/CategoriesEtDashboardTest.php` — créé
- `tests/Functional/Admin/CommandesAdministrationTest.php` — créé
- `tests/Functional/Admin/ComptesAdministrationTest.php` — créé
- `tests/Functional/Admin/ConnexionCompleteAdministrationTest.php` — créé
- `tests/Functional/Admin/MessagesFlashEchappesTest.php` — créé
- `tests/Functional/Admin/PianosAdministrationTest.php` — créé
- `tests/Integration/Admin/AdministrationComptesTest.php` — créé
- `tests/Integration/Admin/OrderRefundedSubscriberTest.php` — créé
- `tests/Integration/Admin/RepositoriesAdministrationTest.php` — créé
- `tests/Integration/Admin/StockAdjusterTest.php` — créé
- `tests/Integration/Admin/StockNonReecritParLOrmTest.php` — créé
- `tests/Integration/Service/CartServiceTest.php` — modifié
- `tests/Integration/Service/CheckoutServiceTest.php` — modifié
- `tests/Unit/Form/EurosEnCentimesTransformerTest.php` — créé
- `tests/Unit/Form/PrixEnEurosTypeTest.php` — créé
- `docs/architecture/overview.md` — modifié
- `docs/architecture/database-schema.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `README.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-04_10-32_Etape-11-back-office.md` — créé

## Résumé des changements

- **Accès :** `/admin` exige `ROLE_ADMIN` **et** une connexion complète (pas d'accès par le seul cookie « se souvenir de moi ») ; `#[IsGranted('ROLE_ADMIN')]` et `#[IsGranted('IS_AUTHENTICATED_FULLY')]` sur chaque contrôleur de `src/Controller/Admin/`, vérifiés par un test d'architecture.
- **Écrans :** tableau de bord (commandes par statut, pianos actifs en rupture), pianos (création, édition, sans suppression), catégories (suppression seulement si vide), commandes et comptes en lecture seule ; chemins `/admin/pianos`, `/admin/categories`, `/admin/commandes`, `/admin/comptes`, identifiants UUID contraints.
- **Actions sensibles :** page de confirmation (GET sans effet), POST avec jeton CSRF propre à l'action et à l'entité, redirection 303 ; jeton faux, vide ou absent : aucune modification.
- **Stock (B5 de l'étape 10) :** `Product::$stock` en `updatable: false` (aucune migration) ; stock saisi à la création, puis modifié uniquement par l'action « Ajuster le stock » (`UPDATE stock = stock + :delta` borné).
- **Commandes :** `ship`, `refund`, `cancel` par `OrderTransitioner` ; remise en stock automatique seulement pour un remboursement depuis `paid` (`OrderRefundedSubscriber`).
- **Comptes :** accorder le rôle admin (compte vérifié seulement), le retirer (pas soi-même, jamais le dernier admin : verrou `FOR UPDATE`), marquer l'email vérifié (sens unique).
- **Prix :** saisis en euros, convertis en centimes en arithmétique entière (`EurosEnCentimesTransformer`), plafond 9 999 999,99 €.
- **Images (B5 de l'étape 7) :** 4 Mo, JPEG/PNG/WebP, de 400×300 à 4000×4000, 16 Mpx max ; PHP 5M / 8M, nginx 8m.
- **`PLAN.md` :** étapes 10 (jamais cochée jusqu'ici, contrôlée dans le code et la fiche du 2026-12-03) et 11 cochées ; ligne « Plus tard » sur l'expédition et le remboursement reformulée (transitions déjà disponibles en back-office).
- **Audit :** flashes EasyAdmin échappés (gabarit surchargé), prix vide refusé proprement, stock initial vide à 0, identifiant (et non email) de l'admin dans les journaux.

## Raison

Étape 11 de `PLAN.md` (back-office) et choix de l'utilisatrice du 2026-12-04 ; ferme les points B5 de l'étape 10 (stock écrasé par l'ORM), B5 de l'étape 7 (taille des images) et le point ouvert sur `#[IsGranted]` du tableau de bord.

## Vérification

Verdict de `verificateur` : **OK** — `lint:container`, `lint:twig` (34 fichiers), `lint:yaml` (34 fichiers), `doctrine:schema:validate` OK ; `--env=test` vise `app_test` ; suite complète : 502 tests, 1759 assertions, 0 échec, 0 avertissement, 0 dépréciation (3 min 40 à 6 min selon les passages).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (étape 11 cochée), « Décisions » (ADR 0007 acceptée, correctifs de l'audit), « Points ouverts » (B5 images, B5 stock, `#[IsGranted]` du tableau de bord et anomalie `curl` retirés ; points reportés de l'audit ajoutés).

## Message de commit proposé

```
feat: back-office EasyAdmin (tableau de bord, pianos, catégories, commandes, comptes, ajustement atomique du stock, transitions et remise en stock au remboursement, ADR 0007)
```
