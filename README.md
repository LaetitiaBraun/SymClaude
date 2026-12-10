# TP-WEB2026-Symfony-With-Claude

[![CI](https://github.com/LaetitiaBraun/SymClaude/actions/workflows/ci.yml/badge.svg)](https://github.com/LaetitiaBraun/SymClaude/actions/workflows/ci.yml)

Création d'un site d'e-commerce sur les instruments de musique à clavier et à cordes frappées.

## Projet instruments de musique

Choix de la famille ou des sortes d'instruments :

Un instruments de musique à clavier et à cordes frappées, le Piano

## Liste des commandes claudes

- [Complètes](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md)
- [Résumé](RESUME.md)

- [Conversation utilisateur/Claude](CONVERSATION.md)

## Prérequis à installer

[Prérequis à installer pour le projet](PREREQUIS.md)

## Plan pour bien débuter

[Plan pour débuter](PLAN.md)

# E-Commerce Sandbox (Symfony 7.4 LTS)

**Objectif** : Présentation d'une famille d'instruments de musique : les instruments à clavier et à cordes frappées, le piano. Ce dépôt contient une plateforme e-commerce factice (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails).

**Public cible** : Passionnés de musique et de piano.

**Langue du projet** : Ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Par contre, il sera dans un second temps mis dans des langues étrangères : 
- anglais
- japonais

Les traductions anglaise et japonaise (`translations/*.en.yaml`, `*.ja.yaml`) ont été rédigées par Claude. L'anglais est relu par l'éditrice ; **la traduction japonaise n'a pas été relue par un locuteur natif**. Seule la version française fait foi.

**Stack** : Symfony 7.4 LTS --webapp | PHP 8.5 | MariaDB 11.4 | Docker en development | ImportMap | AssetMapper | Symfony UX.

**Stack Docker de dev** : 

En `WSL` sous Windows 11, utilisation d'images Docker

5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit). 
- **Langage :** PHP 8.5+ (`declare(strict_types=1);` obligatoire en haut de chaque fichier PHP).
- **ORM :** Doctrine ORM 3.x (Migrations obligatoires, aucun `doctrine:schema:update --force`).
- **Front-end :** Twig + **AssetMapper** (zéro Node.js / Webpack) + **Symfony UX** (`ux-twig-component`, `ux-live-component`, `ux-turbo`).
- **Gestion des Images :** `VichUploaderBundle` + `LiipImagineBundle` pour la génération de miniatures, stockées dans `public/uploads/products/`.
- **Back-office :** `EasyAdminBundle` 5.

**Environnements** : dev (Docker local) ; préproduction publique sur VPS, préparée mais pas encore déployée (serveur et domaine à venir, [ADR 0009](docs/architecture/decisions/0009-preproduction-sur-vps.md)) ; la production se fera dans un second temps. La CI GitHub Actions contrôle chaque push et chaque pull request vers `main`, et publie l'image de production sur `main`.

**Accès de développement** (données de démo, `docker compose exec php php bin/console doctrine:fixtures:load -n`) :

- Site : `http://localhost:8000`
- Back-office : `http://localhost:8000/admin`, réservé à `ROLE_ADMIN`. Connexion par mot de passe requise (le cookie « se souvenir de moi » ne suffit pas). Compte : `admin@example.com` / `password`.
- Comptes clientes de démo : `client1@example.com` et `client2@example.com` / `password`.
- Mot de passe `password` réservé au développement local, jamais en préproduction.

Ports de développement publiés sur `127.0.0.1` uniquement : site `8000`, phpMyAdmin `8080`, Mailpit `8025`, MariaDB `3316`.

**Fonctionnalités** (état au 2026-12-04) :

- catalogue des pianos, fiche détaillée, panier sans compte ;
- commande après connexion, puis paiement factice (`PAYMENT_GATEWAY=fake`, par défaut) : succès, échec ou abandon ;
- back-office EasyAdmin : pianos, catégories, commandes, comptes, stock ;
- son des pianos : accord égrené au survol des cartes du catalogue (bouton « son » coupé par défaut) ; clavier jouable de 4 octaves sur la fiche d'un piano, au clavier d'ordinateur, à la souris ou au toucher ;
- modes clair et sombre.

Détails : [architecture](docs/architecture/overview.md) (§6.6 back-office, §6.7 démonstration) et [Docker](docs/devops/docker-setup.md).

**Déploiement** (préproduction, [guide pas à pas](docs/devops/vps-preprod.md)) : image de production construite et publiée par GitHub Actions, déploiement manuel par `scripts/deployer.sh <sha>`, sauvegardes chiffrées (`scripts/sauvegarder.sh`), limites de la démonstration (bandeau, quota de 3 exemplaires par 24 h, non-indexation). Intégration continue : [github-actions.md](docs/devops/github-actions.md).

