# Papeteko (Magazineko)

Petite application web pour la gestion d'une papeterie (FlightPHP, Twig, SQLite).

## Dependances 

+ php >= 8.2 (avec extensions `pdo_sqlite`, `json`, `mbstring`)
+ composer
+ sqlite3

## Installation du projet

Pour ce faire il faut :

D'abord installer les dependances PHP

```shell

composer install

```

Pour eviter les collisions de configuration perso il faut copier le fichier de configuration par defaut

```shell

cp app/config/config_sample.php app/config/config.php

```

Mettre en place le fichier `.env`

```shell

cp .env.example .env

```

Adapter si besoin les variables dans `.env` (`APP_ENV`, `APP_DEBUG`, `DB_DRIVER`, `DB_SQLITE_PATH`).

Creer les dossiers de cache et de logs s'ils n'existent pas encore

```shell

mkdir -p app/cache/twig app/log

```

## Initialisation de la base de donnees

Les fichiers SQL de creation de schema et de donnees initiales se trouvent dans le repertoire `migrations/`.

Pour creer la base SQLite et inserer les donnees de base (roles, categories, produits, mouvements de stock initiaux et clients), rendre le script executable puis le lancer :

```shell

chmod +x scripts/init_db.sh
./scripts/init_db.sh

```

Si vous souhaitez repartir d'une base vierge (attention : supprime les donnees existantes dans `database.sqlite`) :

```shell

./scripts/init_db.sh --fresh

```

Pour appliquer d'eventuelles nouvelles migrations horodatees via Runway par la suite :

```shell

php runway migrate

```

## Lancer le projet

Demarrer le serveur de developpement PHP :

```shell

php -S localhost:8000 -t public/

```

Puis ouvrir `http://localhost:8000/login` dans votre navigateur (ou `/register` pour creer un premier compte utilisateur).
