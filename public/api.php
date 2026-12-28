<?php
/** Point d'entrée unique de l'API : toutes les adresses /api/... arrivent ici. */
declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('UTC');
require __DIR__ . '/../src/chargement.php';
require __DIR__ . '/../src/routeur.php';
traiter_requete();
