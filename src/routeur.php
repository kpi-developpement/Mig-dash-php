<?php
/** Associe méthode + chemin à une fonction de src/routes/. */
declare(strict_types=1);

/** Routes, dans l'ordre d'essai : [méthode, chemin avec {variables}, fonction]. */
function toutes_les_routes(): array
{
    $r = [];
    foreach (['comptes', 'imports', 'rapports', 'parametres', 'zouheir', 'api_publique', 'powerbi'] as $f) {
        $r = array_merge($r, require __DIR__ . "/routes/$f.php");
    }
    return $r;
}

/** Chemin demandé à partir de « /api », quel que soit le dossier d'installation. */
function chemin_api(): string
{
    $chemin = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $i = strpos($chemin, '/api/');
    return $i === false ? '' : rtrim(substr($chemin, $i), '/');
}

function traiter_requete(): void
{
    $methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    $origine = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origine !== '' && in_array($origine, array_map('trim', explode(',', env('ALLOWED_ORIGINS'))), true)) {
        header("Access-Control-Allow-Origin: $origine");
        header('Vary: Origin');
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE');
        header('Access-Control-Expose-Headers: Content-Disposition');
    }
    if ($methode === 'OPTIONS') {
        http_response_code(204);
        return;
    }
    try {
        $chemin = chemin_api();
        $autreMethode = false;
        foreach (toutes_les_routes() as [$m, $modele, $fonction]) {
            $regex = '~^' . preg_replace('/\\\\\{\w+\\\\\}/', '([^/]+)', preg_quote($modele, '~')) . '$~D';
            if (!preg_match($regex, $chemin, $trouve)) {
                continue;
            }
            if ($m !== $methode) {
                $autreMethode = true;
                continue;
            }
            $res = $fonction(...array_map('rawurldecode', array_slice($trouve, 1)));
            if ($res instanceof ReponseFichier) {
                header("Content-Type: {$res->type}");
                header('Content-Length: ' . strlen($res->contenu));
                foreach ($res->entetes as $nom => $v) {
                    header("$nom: $v");
                }
                echo $res->contenu;
                return;
            }
            repondre_json($res, $res === null ? 204 : (http_response_code() ?: 200));
            return;
        }
        throw $autreMethode ? new ErreurHttp(405, 'Méthode non autorisée') : new ErreurHttp(404, 'Adresse inconnue');
    } catch (ErreurHttp $e) {
        repondre_json(['detail' => $e->detail], $e->statut);
    } catch (ErreurMetier $e) {
        repondre_json(['detail' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        // Le détail technique va dans le journal du serveur, jamais au navigateur.
        error_log('[MIG] ' . get_class($e) . ' : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
        $base = $e instanceof PDOException && in_array((int) $e->getCode(), [1044, 1045, 1049, 2002, 2003, 2006], true);
        repondre_json(['detail' => $base ? 'Base MySQL indisponible' : "Erreur interne du serveur. Consultez le journal d'erreurs PHP."],
            $base ? 503 : 500);
    }
}

/** Réponse 201 (création). @param mixed $v @return mixed */
function cree($v)
{
    http_response_code(201);
    return $v;
}
