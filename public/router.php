<?php
/** Serveur de développement uniquement : php -S 127.0.0.1:8080 -t public public/router.php */
$chemin = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (strpos($chemin, '/api/') !== false) {
    require __DIR__ . '/api.php';
    return true;
}
return false;
