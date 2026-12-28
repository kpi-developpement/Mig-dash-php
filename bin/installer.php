<?php
/**
 * Installation : crée les tables manquantes et le premier compte admin.
 *   php bin/installer.php
 * Sans danger sur la base existante : aucune table ni donnée n'est modifiée.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../src/chargement.php';

$manquantes = array_filter(['pdo_mysql', 'mbstring', 'zip', 'xmlreader', 'dom', 'zlib', 'json'], function ($e) {
    return !extension_loaded($e);
});
if ($manquantes) {
    fwrite(STDERR, 'Extensions PHP à activer : ' . implode(', ', $manquantes) . "\n");
    exit(1);
}
try {
    jwt_secret();
    $sql = preg_replace('/--[^\n]*/', '', file_get_contents(RACINE . '/sql/schema.sql'));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $requete) {
        db()->exec($requete);
    }
    echo 'Tables : ' . count(lignes('SHOW TABLES')) . " présentes.\n";
    if ((int) valeur('SELECT COUNT(*) FROM users') > 0) {
        echo "Comptes existants conservés.\n";
        exit(0);
    }
    $mdp = env('ADMIN_INITIAL_PASSWORD');
    if (strlen($mdp) < 6) {
        fwrite(STDERR, "Renseignez ADMIN_INITIAL_PASSWORD (6 caractères minimum) dans .env, puis relancez.\n");
        exit(1);
    }
    $date = maintenant();
    inserer('users', ['username' => 'admin', 'password_hash' => hacher_mot_de_passe($mdp), 'role' => 'admin', 'active' => 1,
        'must_change_password' => 1, 'created_at' => $date, 'updated_at' => $date]);
    echo "Compte « admin » créé : le mot de passe devra être changé à la première connexion.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Échec : ' . $e->getMessage() . "\n");
    exit(1);
}
