# Papeteko

Petite application web pour gestion d'une papeterie

## Dependances 

+ php >= 8.2
+ composer
+ sqlite3 

## Installation du projet

Pour ce faire il faut :

D'abord les dependances

```shell

composer install

```

Pour eviter les collisions de configuration perso il faut faire ceci

```shell

cp app/config/config_sample.php app/config/config.php

```

Mettre en place le fichier .env

```shell

cp .env.example .env

```

Pour lancer le projet :

```shell

php -S localhost:8000 -t public/

```
