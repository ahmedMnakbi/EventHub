# Répartition du projet EventHub

Équipe : **Ahmed Mnakbi**, **Saker Fradi**, **Khaled Lourimi**.
Le détail des tâches de chacun est dans [TACHES.md](TACHES.md).

## Le principe

Le projet est divisé en trois parties. Chaque membre développe la sienne, la commite avec son compte et la présente à la démo.

| Membre | Partie | Entités |
|---|---|---|
| **Ahmed Mnakbi** | **Base et administration du contenu** : projet, comptes et sécurité, catégories, lieux et zones, événements, types de billets, mise en production | User, Category, Venue, Zone, Event, TicketType |
| **Khaled Lourimi** | **Réservation et paiement** : panier, réservations, Stripe, administration des réservations et des clients | Reservation, ReservationItem, Payment |
| **Saker Fradi** | **Expérience client et suivi** : catalogue, tickets, avis, statistiques, données de démo | Ticket, Review |

## Pourquoi ce découpage

- **La base d'abord.** Le catalogue et les réservations ont besoin des comptes, des événements et des billets. Ahmed a donc commencé, et ses commits sont les premiers du dépôt.
- **Un parcours complet par personne.** Khaled suit l'achat du panier au paiement. Saker suit ce que voit le client : trouver un événement, recevoir son ticket, donner son avis.
- **Peu de fichiers en commun.** Chacun travaille dans ses propres contrôleurs et templates, ce qui limite les conflits.

## Qui fait quelle étape

| Étape | Contenu | Responsable | État |
|---|---|---|---|
| 0–1 | Environnement et initialisation | Ahmed | ✅ |
| 2 | Comptes, connexion, layouts | Ahmed | ✅ |
| 3 | Catégories, lieux et zones | Ahmed | ✅ |
| 4 | Événements, images, types de billets | Ahmed | ✅ |
| – | Modélisation v2 et dossier `docs` | Ahmed | ✅ |
| 5 | Catalogue client | Saker | ⏳ |
| 6a | Panier, réservations, « Mes réservations » | Khaled | ⏳ |
| 6b | Paiement Stripe | Khaled | ⏳ |
| 6c | Tickets : QR code et PDF | Saker | ⏳ |
| 7 | Administration des réservations et des clients | Khaled | ⏳ |
| 8 | Avis et modération | Saker | ⏳ |
| 9 | Statistiques | Saker | ⏳ |
| 10 | Données de démo, pages d'erreur | Saker | ⏳ |
| 10 | Durcissement de la sécurité | Ahmed | ⏳ |
| 11 | Mise en production et hébergement | Ahmed | ⏳ |

Ahmed relit aussi les Pull Requests.

## Ordre de travail

```mermaid
flowchart LR
    E5["5 · Catalogue<br>Saker"]
    E6a["6a · Réservations<br>Khaled"] --> E6b["6b · Stripe<br>Khaled"]
    E6b --> E6c["6c · Tickets<br>Saker"]
    E6a --> E7["7 · Admin réservations<br>Khaled"]
    E6a --> E8["8 · Avis<br>Saker"]
    E6b --> E9["9 · Statistiques<br>Saker"]
    E5 --> E8
    E5 & E6c & E7 & E8 & E9 --> E10["10 · Finitions<br>Saker et Ahmed"]
    E10 --> E11["11 · Production<br>Ahmed"]
```

- Les étapes **5 et 6a commencent en même temps**.
- **6a est prioritaire :** 6b, 6c, 7, 8 et 9 en dépendent.

## Règles d'équipe

1. Une branche par étape (`feature/…`), jamais de commit direct sur `main`.
2. Chacun commite **son propre travail**, depuis son PC et avec son compte.
3. L'auteur ouvre sa Pull Request, un autre membre la relit.
4. On fusionne avec **« Create a merge commit »**, pour garder tous les commits de l'auteur.
5. Si une tâche change de responsable, on met à jour ce fichier et [TACHES.md](TACHES.md).
