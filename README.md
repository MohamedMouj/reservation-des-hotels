# Réservation des hôtels

Application de réservation avec une API Laravel 12 et une interface React.

## Démarrage local

1. Installer les dépendances PHP et préparer la configuration locale :

   ```powershell
   Set-Location backend
   composer install
   Copy-Item .env.example .env
   php artisan key:generate
   ```

2. Configurer la connexion à la base de données dans le fichier `.env` local, puis appliquer les migrations sans réinitialiser les données :

   ```powershell
   php artisan migrate
   php artisan db:seed --class=VilleSeeder
   php artisan serve
   ```

3. Dans un second terminal :

   ```powershell
   Set-Location frontend
   npm install
   npm start
   ```

En développement, `npm start` utilise par défaut l’API `http://127.0.0.1:8000/api`. Cette valeur n’est pas incluse comme repli dans une compilation de production : sans configuration, le frontend utilise `/api` sur la même origine. Pour une API hébergée sur un autre domaine, définir `REACT_APP_API_URL` avant de lancer `npm run build`, par exemple dans `frontend/.env.production` :

```dotenv
REACT_APP_API_URL=https://api.example.ma/api
```

Cette URL est intégrée à la compilation React; reconstruire le frontend après toute modification. Configurer également CORS côté Laravel si le frontend et l’API utilisent des origines différentes. La création de compte publique attribue toujours le rôle client; aucun rôle administrateur ou gérant n’est attribuable depuis l’inscription publique. Un administrateur existant gère les comptes et peut attribuer les rôles depuis l’espace Utilisateurs.

Configurer `APP_LOCALE=fr` en production pour obtenir les messages de validation français et `APP_DEBUG=false` pour empêcher l’exposition des détails d’exception par l’API. Les erreurs serveur inattendues sont présentées dans l’interface par un message générique; le journal API conserve uniquement le type d’exception, le fichier source (nom), la ligne, la route et la méthode. Ne jamais journaliser les corps d’authentification, mots de passe, jetons ou en-têtes d’autorisation.

## Parcours disponibles

- Les visiteurs peuvent parcourir les hôtels par ville via `/villes/:slug`, puis filtrer les chambres par dates, voyageurs, type, prix, disponibilité et distance connue au monument de référence.
- Les clients connectés peuvent réserver une chambre, consulter leurs propres réservations, les annuler avant l’arrivée et publier un avis après un séjour terminé dans l’hôtel.
- Les gérants gèrent les hôtels, les chambres, leurs galeries de photos et les réservations via leur espace dédié.
- Les administrateurs gèrent les utilisateurs, les rôles et les statistiques globales; ils ne disposent pas des opérations hôtelières.
- Les réservations, paiements et avis restent liés à leurs propriétaires. Une chambre, un hôtel ou un utilisateur avec un historique référencé ne peut pas être supprimé en cascade.
- Les photos de ville sont des assets React sous `frontend/public/images/cities/`. Les photos d’hôtels et de chambres sont téléversées vers le disque Laravel `public`; exécuter `php artisan storage:link` pour les servir.

## Organisation par entité

Les classes `User`, `Hotel`, `Room`, `Reservation`, `Payment` et `Avis` utilisent les migrations, modèles Eloquent, contrôleurs et routes API existants. `Ville` et `GalleryPhoto` suivent la même organisation. Les gérants et administrateurs sont des rôles de `User`, pas des tables ou modèles séparés. Les groupes de routes appliquent les rôles requis; les paiements sont également disponibles via `/payments/{payment}/process` pour le client propriétaire et `/payments/{payment}/refund` pour ce client ou un gérant. Un remboursement exige une réservation annulée. Les parcours existants de réservation et d’annulation continuent de traiter automatiquement le paiement; appeler ensuite l’endpoint autonome échoue si le paiement a déjà été traité.

Les appels React par entité sont organisés sous `frontend/src/services/<entité>/service.js`. Les anciens services (`Auth.js`, `GestionHotels.js`, `GestionReservations.js` et `GestionUtilisateurs.js`) restent des façades de compatibilité pour ne pas modifier les pages. Le modèle JavaScript spécifique aux hôtels est sous `frontend/src/models/hotel/model.js`; les autres opérations métier restent dans leurs modèles Laravel quand elles portent sur des données de la réservation ou du paiement.

## Paiements et e-mails

Le seul nouveau mode de paiement est une **simulation de démonstration** : aucun prestataire n’est connecté, aucune carte ni donnée bancaire n’est demandée ou stockée, et aucun débit ou remboursement réel n’a lieu. Les anciennes lignes de paiement en espèces sont conservées pour l’historique, sans nouveau parcours de confirmation ou de remboursement.

Le montant de réservation est calculé par l’API à partir du tarif actuel et du nombre de nuits. `Payment.amount` représente le montant effectivement enregistré comme payé, séparément de `Reservation.prix_total`. Les statistiques indiquent la valeur des réservations confirmées, pas des revenus encaissés.

L’envoi d’e-mails de changement de statut utilise le transport Laravel configuré. Avec le transport local `log` ou `array`, le message n’est pas livré à une boîte e-mail; configurer un transport de messagerie avant d’attendre une livraison réelle.

## Migrations et vérification

Le schéma des réservations existe déjà dans la base utilisée pendant le développement. Son entrée de migration était présente dans la base, mais le fichier source manquait du dépôt; il est restauré sous son nom enregistré. Les migrations suivantes ajoutent l’index de disponibilité, les paiements, les avis et le téléphone facultatif, le catalogue des villes, la capacité entière, la référence facultative du séjour pour les nouveaux avis et les photos des galeries. Elles sont additives; ne réinitialisez pas une base existante. La migration de capacité convertit l’ENUM MySQL `'1'`–`'5'` en `UNSIGNED TINYINT`; MySQL utilise les indices ENUM 1–5, identiques à ces libellés.

Le catalogue des 15 villes est initialisé par `VilleSeeder`, qui peut être exécuté plusieurs fois sans dupliquer les villes. Il rattache uniquement les noms canoniques reconnus et l’alias `Casa`; les valeurs de `hotels.ville` sont conservées. Les villes non reconnues restent sans `ville_id` et sont signalées dans le journal Laravel. Les distances aux monuments ne sont pas préremplies.

**Sur une base existante, ne pas lancer `php artisan db:seed`** : `DatabaseSeeder` appelle `HotelSeeder`, qui peut mettre à jour les hôtels et chambres de démonstration et écraser leurs données actuelles. Exécuter uniquement `php artisan db:seed --class=VilleSeeder` si le catalogue doit être initialisé ou remappé.

Les nouvelles migrations ne sont pas encore appliquées à la base MySQL normale. Ne pas utiliser `migrate:fresh` sur une base contenant des données à conserver. Avant d’appliquer les migrations sur une base partagée, faire une sauvegarde et examiner les villes non reconnues signalées par `VilleSeeder`; elles ne sont jamais mappées automatiquement par supposition. Valider d’abord la conversion de capacité ENUM vers entier sur une copie MySQL jetable et vérifier les valeurs `1` à `5` avant toute utilisation en production.

```powershell
Set-Location backend
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
php artisan test

Set-Location ..\frontend
npm run build
```
