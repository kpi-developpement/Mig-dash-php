<?php
/**
 * Gel automatique du mois précédent. À planifier une fois par jour :
 *   15 6 * * * php /chemin/vers/le/projet/bin/gel_automatique.php
 * Facultatif : l'application fait le même contrôle à l'ouverture.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../src/chargement.php';

try {
    $pages = gel_automatique($argv[1] ?? null);
    echo $pages ? 'Pages figées : ' . implode(', ', $pages) . "\n" : "Rien à figer.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Échec : ' . $e->getMessage() . "\n");
    exit(1);
}
