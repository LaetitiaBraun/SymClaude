# Liste de contrôle manuel (étapes 12 à 18)

Contrôles laissés ouverts dans `PLAN.md`, regroupés dans un ordre qui évite les allers-retours. Cocher au fur et à mesure ; noter tout défaut sous le point concerné (page, langue, mode clair ou sombre, ce qui était attendu).

Durée estimée : 1 h 30 à 2 h sans Stripe, 30 min de plus avec.

## 0. Préparation

- [ ] Stack lancée : `docker compose up -d`, puis http://localhost:8000 s'affiche.
- [ ] Démo rechargée, pour partir d'un état connu : `docker compose exec php php bin/console doctrine:fixtures:load -n`.
  - Efface aussi ton compte `laetitia.pianiste@gmail.com` : utiliser les comptes de démo ci-dessous, ou te réinscrire.
- [ ] Mailpit ouvert dans un onglet : http://localhost:8025 (les emails y restent désormais après un redémarrage).
- [ ] Console du navigateur ouverte (F12, onglet « Console ») : elle sert au contrôle de la CSP pendant tout le parcours.

Comptes de démo (mot de passe `password`) :

| Compte | Rôle | État |
|--------|------|------|
| `admin@example.com` | administrateur | aucune commande, accès au back-office |
| `client1@example.com` | cliente | 4 commandes (en attente, payée, expédiée, annulée) |
| `client2@example.com` | cliente | aucune commande |

Limites de la démo à garder en tête : 2 exemplaires par piano et par ligne, **3 exemplaires payés par compte sur 24 h**. Au-delà, utiliser un autre compte ou recharger la démo.

## 1. Site public : design, animations, CSP (étapes 12 et 18)

À faire en **mode clair puis en mode sombre** (bouton lune/soleil de l'en-tête), et une fois en largeur mobile (F12, mode appareil).

- [ ] Accueil `/` : en-tête, bande de clavier, cartes, pied de page enrichi.
- [ ] Animations brèves, jamais en boucle, rien de gênant (« sans que ça fasse trop »).
- [ ] Survols discrets sur les cartes et les boutons.
- [ ] Mouvement réduit : avec l'option « réduire les animations » du système (Windows : Paramètres > Accessibilité > Effets visuels > Effets d'animation désactivés), plus aucun mouvement.
- [ ] Fiche d'un piano `/piano/…` : image, informations, puis clavier ; rien ne déborde, ni sur ordinateur ni sur mobile.
- [ ] **CSP** : aucun message « Content Security Policy » / « Refused to… » dans la console, sur toutes les pages visitées.

## 2. Pianos droits, image et son (étape 15)

- [ ] Filtre de catégorie sur l'accueil : « Tous les pianos », « Pianos à queue », « Pianos droits » ; le lien actif est marqué.
- [ ] `/?categorie=inconnue` → page 404.
- [ ] Images des pianos droits : même style que les pianos à queue, couvercle fermé.
- [ ] Fiche d'un piano droit : lien de retour vers sa catégorie.
- [ ] Son : activer le bouton son de l'en-tête, survoler une carte de piano à queue puis de piano droit ; le droit doit sonner plus court et plus direct.
- [ ] Clavier jouable sur la fiche d'un piano droit : « Activer le clavier », jouer quelques notes, Espace pour la pédale, Échap pour sortir.

## 3. Langues (étape 14)

- [ ] Sélecteur de langue : passer en anglais puis en japonais depuis plusieurs pages ; on reste sur la même page (filtre de catégorie compris).
- [ ] Revenir au français par le sélecteur, puis ouvrir `/` : le site reste en français (cookie `langue`).
- [ ] Polices japonaises lisibles sur `/ja/` (pas de carrés ni de caractères de repli disgracieux).
- [ ] Pied de page de `/ja/` : mention « japonais non relu par un locuteur natif ».
- [ ] Prix : « 16 500,00 € » en français, « €16,500.00 » en anglais et en japonais.
- [ ] Notes du clavier : Do Ré Mi (fr), C D E (en), ド レ ミ (ja).
- [ ] **Relecture de l'anglais** (anglais britannique : « basket », « catalogue ») sur toutes les pages en `/en/` : noter les tournures à reprendre.

## 4. Compte, commandes et emails (étapes 7, 16 et 18)

L'email d'une commande part dans **la langue où la commande a été passée** : passer une commande en français, une en anglais, une en japonais.

- [ ] Inscription avec une nouvelle adresse (ex. `essai1@example.com`) : message neutre, puis encadré « Ouvrir Mailpit » sur la page de connexion.
- [ ] Mot de passe trop simple refusé, avec le conseil « phrase de plusieurs mots » (fr, en, ja).
- [ ] Email de confirmation dans Mailpit ; le lien confirme l'adresse.
- [ ] « Mon compte » d'un compte non confirmé : encadré Mailpit, bouton « Renvoyer l'email de confirmation ».
- [ ] « Mot de passe oublié » : email dans Mailpit, le lien permet de changer de mot de passe.
- [ ] Avec `client2@example.com` : ajouter un piano au panier, valider la commande, cliquer sur « Payer », puis « Simuler succès » :
  - [ ] email de confirmation de commande dans Mailpit (fr) ;
  - [ ] recommencer en `/en/` puis en `/ja/` : emails en anglais et en japonais.
- [ ] « Simuler échec » : retour au paiement avec un message ; « Simuler abandon » : commande annulée.
- [ ] Annulation par la cliente d'une commande en attente de paiement (bouton dans le détail de la commande) : aucun email, c'est voulu.
- [ ] Expédition simulée : `docker compose exec php php bin/console app:demo:expedier-commandes --minutes=0`, puis :
  - [ ] email d'expédition (transporteur « Transports Pianissimo », numéro `PN-XXXX-XXXX-XXXX`) dans la langue de la commande ;
  - [ ] « Mon compte » > détail de la commande : chronologie (passée, payée, expédiée, livraison estimée à + 5 jours).
- [ ] Dates en anglais au format britannique (« 19 December 2026 »).

## 5. Back-office (étapes 11, 14 et 16)

Connexion avec `admin@example.com` à http://localhost:8000/admin.

- [ ] Commandes : expédier, rembourser une commande payée, annuler une commande en attente (motif obligatoire) ; chaque fois, l'email correspondant arrive dans Mailpit dans la langue de la commande.
- [ ] Pianos : onglets de langue (français, anglais, japonais) à la modification ; colonne « Traductions manquantes ».
- [ ] Pianos : ajuster le stock ; créer un piano avec une image.
- [ ] Comptes : « marquer l'email vérifié » sur un compte non confirmé.
- [ ] Console du navigateur : noter les violations CSP du back-office (un `style="cursor: initial"` du champ d'image est connu et sans gravité).

## 6. Contact et pages légales (étapes 13 et 18)

- [ ] `/contact` : envoyer un message ; il arrive dans Mailpit, adressé à l'éditrice, en français, avec ton adresse en « Répondre à ».
- [ ] Contact en anglais et en japonais : formulaire et message de succès traduits ; **relire le texte anglais du message de succès**.
- [ ] `/mentions-legales` et `/donnees-personnelles` dans les trois langues : avertissement « seule la version française fait foi » sur `/en/` et `/ja/`.
- [ ] **Relire la phrase sur Google** dans « Données personnelles » (paragraphe « le fournisseur de la messagerie de l'éditrice (Gmail, service de Google) ») et sa version anglaise.

## 7. Paiement Stripe en mode test (étape 17, facultatif)

Préalable : un compte Stripe en mode test (gratuit, sans activation). Procédure complète : `docs/devops/docker-setup.md` § 8. **Ne jamais coller une clé dans une conversation avec Claude.**

- [ ] `.env.local` : `PAYMENT_GATEWAY=stripe` et ta clé `sk_test_…` (ou `rk_test_…`).
- [ ] `docker compose --env-file .env.local --profile stripe up -d stripe-cli`, puis `docker compose --profile stripe logs stripe-cli` pour le secret `whsec_…`, recopié dans `.env.local` (`STRIPE_WEBHOOK_SECRET`), puis `docker compose exec php php bin/console cache:clear`.
- [ ] Carte `4242 4242 4242 4242` (date future, CVC quelconque) : commande payée, email dans Mailpit, paiement visible dans le tableau de bord Stripe.
- [ ] Carte `4000 0000 0000 0002` : refusée, commande toujours en attente de paiement.
- [ ] Carte `4000 0025 0000 3155` : fenêtre 3-D Secure, puis paiement.
- [ ] Remboursement depuis le back-office : remboursement visible chez Stripe.
- [ ] Rupture de stock : deux comptes paient le dernier exemplaire ; le second paiement est libéré, sa commande annulée avec un email.
- [ ] Pages légales avec Stripe actif : Stripe cité comme sous-traitant ; **relire ces textes** (fr, en).
- [ ] Revenir à la simulation : `PAYMENT_GATEWAY=fake` dans `.env.local`, `cache:clear`, `docker compose --profile stripe stop stripe-cli`.

## 8. Décision à prendre

- [x] Limiteurs sans verrou (audit du 2026-12-16, B3) : des requêtes simultanées peuvent dépasser un peu les limites. **Risque accepté le 2026-12-17** (pas de `symfony/lock`).

## Après les contrôles

Transmettre à Claude la liste des défauts relevés (numéro du point, page, langue, mode). Les cases cochées seront reportées dans `PLAN.md`.
