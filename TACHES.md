# Tâches de chaque membre

Vue d'ensemble et ordre de travail : [REPARTITION.md](REPARTITION.md). Règles métier : [PLAN.md](PLAN.md). Installation : [README.md](README.md).

Cochez vos tâches (`[x]`) dans la même Pull Request que le code.

## Avant de commencer (Saker et Khaled)

- [ ] Accepter l'invitation GitHub
- [ ] Installer le projet avec le [README](README.md)
- [ ] Régler `git config user.name` et `user.email` avec **l'email de son compte GitHub**
- [ ] Lire le code existant d'un module complet, par exemple les zones : `Zone.php`, `ZoneType.php`, `ZoneController.php`, `templates/admin/zone/`

---

## Ahmed Mnakbi : base et administration du contenu

### Étapes 0 à 4 : fait

- [x] Initialisation Symfony 7.4, base de données, dépôt GitHub
- [x] Inscription, connexion, limitation des tentatives, comptes désactivés
- [x] Mon compte : profil et mot de passe
- [x] Layouts du site et du back-office
- [x] CRUD des catégories, des lieux et des zones
- [x] CRUD des événements avec plusieurs images, et des types de billets par zone
- [x] Modélisation v2, documents du dossier `docs`

### Pendant les étapes 5 à 9

- [ ] Relire les Pull Requests de Saker et Khaled
- [ ] Corriger les bugs de sa partie

### Étape 10 : durcissement (`feature/securite`)

- [x] Politique CSP avec NelmioSecurityBundle
- [x] Menu du back-office repliable sur mobile, test responsive de toutes les pages
- [x] `composer audit` sans alerte, relecture des accès et des jetons CSRF

### Étape 11 : production (`feature/production`)

- [x] Configuration de production et guide de déploiement (`docs/DEPLOIEMENT.md`)
- [ ] `APP_ENV=prod`, secret fort, assets compilés
- [ ] Hébergement gratuit, HTTPS, base de données en ligne
- [ ] Mise à jour finale du README

**À savoir présenter :** modélisation, authentification, upload sécurisé, règles des zones et des billets, déploiement.

---

## Khaled Lourimi : réservation et paiement

### Étape 6a : panier et réservations (`feature/reservations`), **prioritaire**

- [x] Énumération `ReservationStatus` (en attente, confirmée, annulée)
- [x] Entités `Reservation` et `ReservationItem`, avec leur migration
- [x] Calcul des places restantes : quantité − billets des réservations non annulées
- [x] Panier en session, pour **un seul événement** : ajouter, modifier, retirer, vider
- [x] Validation du panier dans une **transaction** avec verrou, pour éviter la survente
- [x] Prix relus en base et copiés dans `unitPrice`, jamais reçus du navigateur
- [x] « Mes réservations » : liste, détail, annulation si l'événement n'a pas eu lieu
- [x] `ReservationVoter` : un client ne voit que ses réservations
- [x] Refuser la suppression d'un événement, d'un billet ou d'une zone déjà réservés (voir les commentaires « Step 6 » dans `EventController` et `TicketTypeController`)

**Terminé quand :** un client réserve, retrouve sa réservation et l'annule ; les places reviennent en vente ; l'URL de la réservation d'un autre client renvoie 403.

### Étape 6b : paiement Stripe (`feature/paiement`)

- [ ] Valider la devise de test avec le professeur (Stripe ne gère pas le dinar)
- [x] Compte Stripe en mode test, clés dans `.env.local` (**jamais dans git**)
- [x] Énumération `PaymentStatus`, entité `Payment`, migration
- [x] Redirection vers Stripe Checkout, avec le montant calculé côté serveur (autoriser `https://checkout.stripe.com` dans `form-action` de la CSP, et mettre `data-turbo="false"` sur le formulaire)
- [x] Webhook avec **vérification de la signature** : c'est lui qui confirme la réservation
- [x] Pages de retour « paiement réussi » et « paiement annulé »
- [x] Choisir que faire d'une réservation jamais payée (annulation après un délai, sinon ses places restent bloquées)

**Terminé quand :** la carte de test confirme la réservation, et un faux appel au webhook est refusé.

### Étape 7 : administration (`feature/admin-reservations`)

- [ ] Liste des réservations : recherche, filtre par statut, pagination
- [ ] Détail et changement de statut
- [ ] Liste des clients, leurs réservations, activation et désactivation
- [ ] Empêcher un administrateur de désactiver son propre compte

**Terminé quand :** un compte désactivé ne peut plus se connecter, et toutes les actions sont en POST avec jeton CSRF.

**À savoir présenter :** transaction et survente, Voter, parcours Stripe, webhook signé.

---

## Saker Fradi : expérience client et suivi

### Étape 5 : catalogue (`feature/catalogue`), **à commencer tout de suite**

- [x] Liste des événements **publiés et non passés**, avec pagination
- [x] Recherche et filtres : mot-clé, catégorie, ville, période, prix maximum
- [x] Tri limité à une liste autorisée de colonnes
- [x] Page détail : galerie d'images, lieu, dates, billets avec zone et prix
- [x] Prix « à partir de », derniers événements sur la page d'accueil

**Terminé quand :** un brouillon est introuvable, même par son URL (404), et `' OR 1=1 --` ou `%` dans la recherche ne renvoient rien d'anormal.

### Étape 6c : tickets (`feature/tickets`), après 6b

- [ ] Entité `Ticket` : numéro de série unique et non devinable, migration
- [ ] Un ticket par place, créé quand la réservation est confirmée (une seule fois)
- [ ] QR code et PDF (par exemple `endroid/qr-code` et `dompdf/dompdf`)
- [ ] Téléchargement réservé au propriétaire, PDF stockés hors du dossier `public`

**Terminé quand :** une réservation de 3 places donne 3 tickets, et un autre client ne peut pas les télécharger.

### Étape 8 : avis (`feature/avis`), après 6a

- [ ] Entité `Review` liée à la réservation, migration
- [ ] Formulaire sur une réservation **confirmée**, un seul avis par réservation
- [ ] Modération dans le back-office : approuver, supprimer
- [ ] Avis approuvés et note moyenne sur la page de l'événement

**Terminé quand :** un avis contenant `<script>` s'affiche comme du texte, et un avis sans réservation confirmée est refusé.

### Étape 9 : statistiques (`feature/statistiques`), après 6b

- [ ] Chiffre d'affaires total et par mois, billets vendus
- [ ] Top 5 des événements, taux de remplissage, nouveaux clients
- [ ] Graphiques Chart.js sur le tableau de bord

**Terminé quand :** les chiffres correspondent à un calcul fait à la main sur les données de démo.

### Étape 10 : finitions (`feature/demo`)

- [ ] Données de démo dans `AppFixtures`
- [ ] Pages d'erreur 403, 404 et 500 aux couleurs du site

**À savoir présenter :** requêtes de recherche sécurisées, génération des tickets, règle des avis, calcul des statistiques.

---

## Points communs entre Saker et Khaled

Ces noms sont fixés à l'avance, pour que les étapes 5 et 6a avancent en parallèle :

| Élément | Nom | Fait par |
|---|---|---|
| Liste des événements | route `app_event_index`, `/evenements` | Saker |
| Page d'un événement | route `app_event_show`, `/evenements/{id}-{slug}` | Saker |
| Ajout au panier | route `app_cart_add`, POST `/panier/ajouter/{id}` (`id` du type de billet), champ `quantity`, jeton CSRF `cart-add-{id}` | Khaled |
| Places restantes | `TicketTypeRepository::getRemaining(TicketType $type): int` | Khaled |

Tant que la partie de Khaled n'est pas fusionnée, Saker affiche la quantité totale et laisse le bouton « Réserver » désactivé.

## Vérifications avant chaque Pull Request

- [ ] `php bin/console lint:twig templates` et `php bin/console lint:container`
- [ ] `php bin/console doctrine:schema:validate`
- [ ] Formulaires et actions protégés par un jeton CSRF, aucune modification en GET
- [ ] Aucun `|raw` sur une saisie, aucune requête SQL concaténée
- [ ] Aucun `style=""` ni script dans les templates (bloqués par la CSP, voir le README)
- [ ] `php vendor/bin/phpunit` passe
- [ ] Page testée sur mobile (F12)
- [ ] Je peux expliquer chaque ligne de mon code
