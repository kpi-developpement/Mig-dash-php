<?php
/** Requête et réponse HTTP. Toutes les erreurs de l'API ont la forme {"detail": "..."}. */
declare(strict_types=1);

class ErreurHttp extends Exception
{
    /** @var int */
    public $statut;
    /** @var mixed */
    public $detail;

    /** @param mixed $detail */
    public function __construct(int $statut, $detail)
    {
        parent::__construct(is_string($detail) ? $detail : 'Erreur');
        $this->statut = $statut;
        $this->detail = $detail;
    }
}

/** Erreur métier (fichier invalide, barème refusé…) : renvoyée en 422. */
class ErreurMetier extends Exception
{
}

/** Fichier produit par une route (Excel, CSV). */
class ReponseFichier
{
    /** @var string */
    public $contenu;
    /** @var string */
    public $type;
    /** @var array<string,string> */
    public $entetes;

    public function __construct(string $contenu, string $type, string $nom, array $entetes = [])
    {
        $this->contenu = $contenu;
        $this->type = $type;
        $this->entetes = ['Content-Disposition' => 'attachment; filename="' . $nom . '"'] + $entetes;
    }
}

/** @param mixed $v */
function json($v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
}

/** @param mixed $donnees */
function repondre_json($donnees, int $statut = 200): void
{
    http_response_code($statut);
    if ($statut === 204) {
        return;
    }
    header('Content-Type: application/json; charset=utf-8');
    if ($statut === 401) {
        header('WWW-Authenticate: Bearer');
    }
    echo json($donnees);
}

/** Corps JSON de la requête. */
function corps_json(): array
{
    $brut = file_get_contents('php://input');
    $v = json_decode($brut === '' || $brut === false ? '{}' : $brut, true);
    if (!is_array($v)) {
        throw new ErreurHttp(422, 'Corps JSON invalide.');
    }
    return $v;
}

/**
 * Paramètres d'URL, chacun en liste : PHP ne garde que le dernier de
 * « dept=13&dept=84 », alors que l'interface en envoie plusieurs.
 */
function parametres_url(): array
{
    static $p = null;
    if ($p !== null) {
        return $p;
    }
    $p = [];
    foreach (explode('&', $_SERVER['QUERY_STRING'] ?? '') as $morceau) {
        if ($morceau === '') {
            continue;
        }
        $kv = explode('=', $morceau, 2);
        $p[urldecode($kv[0])][] = urldecode($kv[1] ?? '');
    }
    return $p;
}

function url_texte(string $nom): ?string
{
    $v = parametres_url()[$nom] ?? null;
    return $v === null ? null : end($v);
}

/** @return string[] */
function url_liste(string $nom): array
{
    return parametres_url()[$nom] ?? [];
}

function url_entier(string $nom, ?int $defaut = null, ?int $min = null, ?int $max = null): ?int
{
    $v = url_texte($nom);
    if ($v === null) {
        return $defaut;
    }
    if (!preg_match('/^[+-]?\d{1,18}$/', trim($v))) {
        throw new ErreurHttp(422, "Paramètre « $nom » : nombre entier attendu.");
    }
    $n = (int) $v;
    if (($min !== null && $n < $min) || ($max !== null && $n > $max)) {
        throw new ErreurHttp(422, "Paramètre « $nom » hors limites.");
    }
    return $n;
}

/** Date « AAAA-MM-JJ » de l'URL. */
function url_date(string $nom): ?string
{
    $v = url_texte($nom);
    if ($v === null || $v === '') {
        return null;
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        throw new ErreurHttp(422, "Paramètre « $nom » : date attendue au format AAAA-MM-JJ.");
    }
    return substr($v, 0, 10);
}

/**
 * Champ d'un corps JSON, avec contrôle de type.
 * @return mixed
 */
function champ(array $corps, string $nom, string $type, $defaut = null)
{
    if (!array_key_exists($nom, $corps) || $corps[$nom] === null) {
        return $defaut;
    }
    $v = $corps[$nom];
    if ($type === 'texte' && is_string($v)) {
        return $v;
    }
    if ($type === 'booleen' && is_bool($v)) {
        return $v;
    }
    if (($type === 'textes' || $type === 'entiers') && is_array($v)) {
        foreach ($v as $x) {
            if ($type === 'textes' ? !is_string($x) : !is_int($x)) {
                throw new ErreurHttp(422, "Champ « $nom » invalide.");
            }
        }
        return array_values($v);
    }
    throw new ErreurHttp(422, "Champ « $nom » invalide.");
}

function longueur(string $v, string $libelle, int $min, ?int $max = null): string
{
    $n = mb_strlen($v);
    if ($n < $min) {
        throw new ErreurHttp(422, "$libelle : $min caractères minimum.");
    }
    if ($max !== null && $n > $max) {
        throw new ErreurHttp(422, "$libelle : $max caractères maximum.");
    }
    return $v;
}
