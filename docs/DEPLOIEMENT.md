# Mise en ligne d'EventHub

Ce guide installe le site chez **alwaysdata** (offre gratuite), puis explique comment le mettre à jour et revenir en arrière. La procédure reste la même à chaque nouvelle version.

> Remplacez partout `VOTRE_COMPTE` par le nom du compte alwaysdata. Les mots de passe et les clés ne vont que dans le fichier `.env.local` **du serveur**, jamais dans git.

## L'hébergeur

Informations relevées en décembre 2026, à vérifier avant l'inscription.

| Point | Offre gratuite d'alwaysdata |
|---|---|
| Espace et mémoire | 1 Go (fichiers et bases compris), 256 Mo de RAM ([tarifs](https://help.alwaysdata.com/en/docs/admin-billing/billing/public-cloud-prices/)) |
| Usage | Non lucratif, un seul compte gratuit par personne |
| Adresse | `VOTRE_COMPTE.alwaysdata.net` seulement, pas de nom de domaine personnel |
| PHP | Jusqu'à 8.6, dont 8.2 ([PHP](https://help.alwaysdata.com/en/docs/web-hosting/languages/php/configuration/)), derrière Apache : les fichiers `.htaccess` fonctionnent |
| Base de données | MariaDB, 11.8 sur les nouveaux comptes ([journal](https://changelog.alwaysdata.com/?year=2026)) |
| Outils | SSH et Composer déjà installés |
| HTTPS | Certificat fourni pour les adresses `alwaysdata.net` ([certificats](https://help.alwaysdata.com/en/docs/web-hosting/sites/ssl-tls/lets-encrypt/)) |
| Sauvegardes | 3 jours |

**Attention :** un compte gratuit de moins d'un an est suspendu si personne ne se connecte à l'interface d'administration pendant 120 jours ([règle](https://help.alwaysdata.com/en/docs/admin-billing/profile/suspension/)). Il suffit de s'y reconnecter pour le réactiver. Pensez à le faire avant la démo.

---

## Première installation

### 1. Créer le compte et la base

Dans l'interface d'administration d'alwaysdata :

1. Créez un compte avec l'offre gratuite.
2. **Environnement → PHP** : choisissez PHP 8.2 ou plus récent, et ajoutez `extension = intl.so` et `extension = bcmath.so` aux réglages de `php.ini` ([extensions](https://help.alwaysdata.com/en/docs/web-hosting/languages/php/extensions/)). `bcmath` sert au calcul exact des prix ; sa présence n'est pas documentée, d'où la vérification à l'étape 2. Les autres extensions nécessaires (`gd`, `pdo_mysql`, `mbstring`, `zip`…) sont déjà actives.
3. **Bases de données → MySQL** : créez une base et un utilisateur qui n'a accès qu'à cette base, avec un mot de passe long. Notez les noms exacts affichés.

### 2. Récupérer le code

Connectez-vous en SSH avec l'utilisateur créé en même temps que le compte :

```bash
ssh VOTRE_COMPTE@ssh-VOTRE_COMPTE.alwaysdata.net
php -v                           # 8.2 ou plus
php -m | grep -E 'intl|bcmath'   # doit afficher les deux
git clone https://github.com/ahmedMnakbi/EventHub.git ~/eventhub
cd ~/eventhub
```

### 3. Écrire `.env.local` (avant `composer install`)

Sans ce fichier, l'application démarre en mode `dev` et cherche des outils qui ne sont pas installés en production.

Générez d'abord un secret, propre au serveur :

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Demandez ensuite sa version exacte à la base :

```bash
mysql -h mysql-VOTRE_COMPTE.alwaysdata.net -u UTILISATEUR -p -e "SELECT VERSION();"
```

Créez le fichier avec `nano .env.local` :

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=COLLER_LE_SECRET_ICI
DEFAULT_URI=https://VOTRE_COMPTE.alwaysdata.net
DATABASE_URL="mysql://UTILISATEUR:MOT_DE_PASSE@mysql-VOTRE_COMPTE.alwaysdata.net:3306/NOM_DE_LA_BASE?serverVersion=VERSION-MariaDB&charset=utf8mb4"
```

- `VERSION` est le numéro à trois chiffres affiché par la commande, par exemple `serverVersion=11.8.3-MariaDB`.
- Si le mot de passe contient `@`, `:`, `/`, `#`, `%` ou `$`, ces caractères doivent être encodés (`@` devient `%40`). Le plus simple est de n'utiliser que des lettres et des chiffres, avec un mot de passe plus long.

Rendez le fichier illisible pour les autres utilisateurs :

```bash
chmod 600 .env.local
```

### 4. Installer l'application

```bash
composer install --no-dev --optimize-autoloader
php bin/console importmap:install
php bin/console asset-map:compile
php bin/console doctrine:migrations:migrate -n
php bin/console app:create-admin votre.email@exemple.com
php bin/console cache:clear
```

| Commande | Rôle |
|---|---|
| `composer install --no-dev` | Installe les dépendances sans les outils de développement (profiler, maker, fixtures) |
| `importmap:install` | Télécharge Bootstrap, Stimulus… dans `assets/vendor/`. `composer install` la lance déjà ; la relancer est sans risque |
| `asset-map:compile` | Copie le CSS et le JavaScript dans `public/assets/`, avec un nom qui change à chaque version |
| `doctrine:migrations:migrate` | Crée les tables |
| `app:create-admin` | Crée le compte administrateur ; le mot de passe est demandé sans être affiché |

### 5. Vérifier les droits d'écriture

PHP doit pouvoir écrire dans deux dossiers : `var/` (cache, sessions, logs) et `public/uploads/` (images des événements).

```bash
mkdir -p public/uploads/events
chmod -R u+rwX,o-rwx var
chmod -R u+rwX public/uploads
```

N'utilisez jamais `chmod 777` : tous les utilisateurs du serveur pourraient alors modifier ces fichiers.

### 6. Déclarer le site

**Web → Sites → Ajouter un site** (ou modifiez le site créé par défaut) :

- **Adresse :** `VOTRE_COMPTE.alwaysdata.net`
- **Type :** PHP
- **Répertoire racine :** le dossier `eventhub/public`, **jamais `eventhub`**. Sinon `.env.local` et tout le code seraient accessibles depuis le web.
- **SSL :** cochez **Forcer le HTTPS**.

Le fichier `public/.htaccess` envoie ensuite à Symfony toutes les adresses qui ne sont pas des fichiers.

### 7. Dire à Symfony que le site est en HTTPS

Chez alwaysdata, un proxy reçoit la connexion HTTPS, puis contacte Apache en HTTP avec l'en-tête `X-Forwarded-Proto` ([documentation](https://help.alwaysdata.com/en/docs/web-hosting/sites/http-stack/)). Symfony ignore cet en-tête tant qu'on ne lui a pas dit à quel proxy faire confiance. Sans ce réglage, il croit être en HTTP et redirige vers HTTPS sans fin.

L'adresse du proxy n'est pas documentée. Pour la connaître, créez un fichier **temporaire** :

```bash
cat > public/verif.php <<'PHP'
<?php
header('Content-Type: text/plain');
foreach (['REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_PROTO', 'HTTPS'] as $cle) {
    echo $cle, ' = ', $_SERVER[$cle] ?? '(absent)', "\n";
}
PHP
```

Ouvrez `https://VOTRE_COMPTE.alwaysdata.net/verif.php`, notez le résultat, puis **supprimez le fichier** : `rm public/verif.php`.

| Résultat | Réglage |
|---|---|
| `REMOTE_ADDR` n'est pas votre adresse IP publique : c'est celle du proxy | Ajoutez à `.env.local` les deux lignes ci-dessous |
| `REMOTE_ADDR` est votre adresse IP et `HTTPS = on` | Rien à faire |
| `REMOTE_ADDR` est votre adresse IP et `HTTPS` est absent | Dans **Web → Configuration → Apache**, ajoutez `SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on`. C'est sans danger ici, car le proxy d'alwaysdata efface cet en-tête s'il vient du visiteur |

```dotenv
SYMFONY_TRUSTED_PROXIES=ADRESSE_DU_PROXY
SYMFONY_TRUSTED_HEADERS=x-forwarded-for,x-forwarded-proto
```

Plusieurs adresses se séparent par des virgules. Ne mettez jamais `0.0.0.0/0` ni `REMOTE_ADDR` : n'importe qui pourrait alors se faire passer pour une autre adresse IP et contourner la limite de tentatives de connexion.

### 8. Activer le paiement Stripe (mode test)

À faire une fois le site accessible en HTTPS. Sans ces réglages, le site fonctionne, mais « Payer » affiche que le paiement n'est pas disponible.

1. Dans le tableau de bord Stripe, en **environnement de test**, créez un webhook vers `https://VOTRE_COMPTE.alwaysdata.net/paiement/webhook`, avec deux événements seulement : `checkout.session.completed` et `checkout.session.expired`.
2. Ajoutez à `.env.local` la clé secrète de test et le secret de **ce** webhook. Celui affiché par `stripe listen` ne sert qu'en local :

   ```dotenv
   STRIPE_SECRET_KEY=sk_test_...
   STRIPE_WEBHOOK_SECRET=whsec_...
   ```

   Une clé de production est refusée par l'application. Ne changez pas `STRIPE_CURRENCY`, qui doit rester en minuscules (`eur`).
3. Lancez `php bin/console cache:clear`, puis payez une réservation avec la carte `4242 4242 4242 4242` : elle doit passer à « Confirmée » en quelques secondes.

### 9. Annuler les réservations impayées

Leurs places reviennent en vente toutes seules au bout de 100 minutes. Une tâche planifiée met aussi à jour leur statut. Dans **Avancé → Tâches planifiées** ([documentation](https://help.alwaysdata.com/en/docs/web-hosting/tasks/)), ajoutez une commande, toutes les 15 minutes :

```bash
php $HOME/eventhub/bin/console app:cancel-unpaid-reservations
```

### Ce que la production ajoute

Le fichier `config/packages/production.yaml` n'agit qu'en mode `prod` :

- redirection de HTTP vers HTTPS, et en-tête **HSTS** : le navigateur n'utilise plus que HTTPS pendant 30 jours ;
- erreurs écrites dans `var/log/prod-AAAA-MM-JJ.log`, conservées 14 jours.

Les cookies de session et « se souvenir de moi » reçoivent l'attribut `Secure` automatiquement, dès que Symfony sait qu'il est en HTTPS.

---

## Mettre à jour le site

À faire après chaque fusion sur `main` à mettre en ligne.

### 1. Sauvegarder

Toujours **avant** les migrations. Les sauvegardes restent hors du dossier du projet :

```bash
mkdir -p ~/sauvegardes && chmod 700 ~/sauvegardes
cd ~/eventhub
git rev-parse --short HEAD        # notez la version actuelle
mysqldump -h mysql-VOTRE_COMPTE.alwaysdata.net -u UTILISATEUR -p --single-transaction NOM_DE_LA_BASE > ~/sauvegardes/base-$(date +%F-%H%M).sql
tar czf ~/sauvegardes/images-$(date +%F-%H%M).tar.gz public/uploads
ls -lh ~/sauvegardes              # les fichiers ne doivent pas être vides
```

Supprimez les anciennes sauvegardes de temps en temps, elles comptent dans le quota de 1 Go.

### 2. Installer la nouvelle version

```bash
git pull --ff-only
composer install --no-dev --optimize-autoloader
php bin/console importmap:install
rm -rf public/assets
php bin/console asset-map:compile
php bin/console doctrine:migrations:migrate -n
php bin/console cache:clear
```

Le site peut afficher des erreurs pendant une ou deux minutes : évitez de le faire pendant la démo.

Si la nouvelle version demande une nouvelle variable, par exemple les clés Stripe, ajoutez-la à `.env.local` avant ces commandes.

### 3. Revenir en arrière

Reprenez la version notée avant la mise à jour :

```bash
git checkout VERSION_NOTEE
composer install --no-dev --optimize-autoloader
php bin/console importmap:install
rm -rf public/assets
php bin/console asset-map:compile
```

Si la mise à jour contenait une migration, restaurez aussi la base. **Tout ce qui a été enregistré depuis la sauvegarde est perdu.** Videz d'abord la base, sinon les tables ajoutées par la nouvelle version resteraient :

```bash
php bin/console doctrine:schema:drop --full-database --force
mysql -h mysql-VOTRE_COMPTE.alwaysdata.net -u UTILISATEUR -p NOM_DE_LA_BASE < ~/sauvegardes/NOM_DE_LA_SAUVEGARDE.sql
php bin/console cache:clear
```

Si des images manquent, restaurez-les avec `tar xzf ~/sauvegardes/NOM_DE_LA_SAUVEGARDE.tar.gz`, depuis `~/eventhub`.

Une fois le problème corrigé, `git checkout main` permet de reprendre les mises à jour normales.

---

## Données de démonstration

Les fixtures ne sont pas installées en production, et `doctrine:fixtures:load` **vide la base** : ne l'utilisez jamais sur le serveur. Saisissez les événements dans le back-office, avec leurs images.

## Vérifications après chaque mise en ligne

- [ ] `http://…` redirige vers `https://…`
- [ ] La page d'accueil, `/connexion` et `/inscription` s'affichent avec leur style
- [ ] La connexion, la déconnexion et `/admin` fonctionnent avec le compte administrateur
- [ ] Dans F12 → Application → Cookies, le cookie `PHPSESSID` est `Secure` et `HttpOnly`
- [ ] Une adresse inventée affiche une erreur 404 simple, sans détail technique
- [ ] `/_profiler` renvoie 404
- [ ] `/.env.local` et `/composer.json` renvoient 404
- [ ] `/uploads/events/test.php` renvoie 403 : le `.htaccess` des uploads est bien actif
- [ ] `/verif.php` renvoie 404
- [ ] Une image ajoutée à un événement s'affiche
- [ ] Une réservation payée avec la carte de test passe à « Confirmée », et son annulation la rembourse
- [ ] `php bin/console doctrine:migrations:up-to-date` répond que tout est à jour

## Problèmes fréquents

Regardez d'abord `var/log/prod-….log`, puis `~/admin/logs/apache/apache.log` si Symfony n'a rien écrit.

| Problème | Solution |
|---|---|
| Trop de redirections | Symfony ne sait pas qu'il est en HTTPS : refaire l'étape 7 |
| Erreur 500 sur toutes les pages, aucun log Symfony | Droits d'écriture sur `var/`, ou version de PHP trop ancienne |
| `DebugBundle not found` ou `WebProfilerBundle not found` | `.env.local` absent, ou sans `APP_ENV=prod` |
| Seule la page d'accueil fonctionne, les autres renvoient 404 | `public/.htaccess` manquant, ou mauvais répertoire racine |
| Page sans style | `php bin/console importmap:install`, puis `php bin/console asset-map:compile` |
| Une modification du CSS n'apparaît pas | `rm -rf public/assets`, puis `asset-map:compile` |
| `mysql` ou `mysqldump` : commande introuvable | Utiliser `mariadb` et `mariadb-dump`, avec les mêmes options |
| `Access denied for user` | Identifiants de `DATABASE_URL`, ou caractère spécial non encodé |
| `composer install` s'arrête avec `Killed` | Mémoire insuffisante : lancer la commande sur son PC dans une copie propre du projet, puis envoyer le dossier `vendor/` en SFTP |
| `composer install` réclame `ext-bcmath` | Ajouter `extension = bcmath.so` à `php.ini`, puis se reconnecter en SSH |
| Le paiement réussit, mais la réservation reste « En attente » | Webhook : vérifier son adresse et `STRIPE_WEBHOOK_SECRET`, puis les réponses reçues dans le tableau de bord Stripe |
| « Compte suspendu » | Se connecter à l'interface d'administration d'alwaysdata |
