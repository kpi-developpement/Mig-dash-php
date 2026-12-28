<?php
/** Charge tout le code de l'application (utilisé par public/api.php et bin/). */
declare(strict_types=1);

foreach (['config', 'http', 'outils', 'db', 'departements', 'auth', 'lecture_fichiers', 'ecriture_xlsx',
    'services/jeu', 'services/sources', 'services/indicateurs', 'services/chef', 'services/parametres',
    'services/prime', 'services/zone', 'services/rapports', 'services/import', 'services/sources_libres',
    'services/exports'] as $fichier) {
    require_once __DIR__ . "/$fichier.php";
}
