<?php
/**
 * Configuration : fichier .env à la racine du projet, ou variables
 * d'environnement du serveur (prioritaires).
 */
declare(strict_types=1);

const RACINE = __DIR__ . '/..';
const EXTENSIONS_IMPORT = ['.xlsx', '.xlsm', '.xls', '.csv'];

/** Lit le fichier .env une seule fois : CLE=valeur, # pour les commentaires. */
function fichier_env(): array
{
    static $valeurs = null;
    if ($valeurs !== null) {
        return $valeurs;
    }
    $valeurs = [];
    $chemin = getenv('MIG_ENV_FILE') ?: RACINE . '/.env';
    if (!is_file($chemin)) {
        return $valeurs;
    }
    foreach (file($chemin, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $ligne) {
        $ligne = trim($ligne);
        if ($ligne === '' || $ligne[0] === '#' || strpos($ligne, '=') === false) {
            continue;
        }
        [$cle, $valeur] = explode('=', $ligne, 2);
        $valeur = trim($valeur);
        $n = strlen($valeur);
        if ($n >= 2 && ($valeur[0] === '"' || $valeur[0] === "'") && $valeur[$n - 1] === $valeur[0]) {
            $valeur = substr($valeur, 1, -1);
        }
        $valeurs[trim($cle)] = $valeur;
    }
    return $valeurs;
}

function env(string $cle, string $defaut = ''): string
{
    $v = getenv($cle);
    if ($v !== false) {
        return $v;
    }
    return fichier_env()[$cle] ?? $defaut;
}

function env_int(string $cle, int $defaut): int
{
    $v = trim(env($cle, (string) $defaut));
    return preg_match('/^-?\d+$/', $v) ? (int) $v : $defaut;
}

/** Secret de signature des jetons : l'application refuse de démarrer sans lui. */
function jwt_secret(): string
{
    $s = env('JWT_SECRET');
    if (strlen($s) < 16 || $s === 'A_REMPLACER_PAR_UNE_LONGUE_CHAINE_ALEATOIRE') {
        throw new RuntimeException('JWT_SECRET absent ou trop court dans .env (16 caractères minimum).');
    }
    return $s;
}
