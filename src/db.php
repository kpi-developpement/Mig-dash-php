<?php
/** Accès MySQL (PDO). Toutes les requêtes passent par des paramètres liés. */
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            env('DB_HOST', '127.0.0.1'), env_int('DB_PORT', 3306), env('DB_NAME', 'mig_dashboard'));
        $pdo = new PDO($dsn, env('DB_USER', 'mig_app'), env('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 10,
        ]);
    }
    return $pdo;
}

function requete(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    foreach (array_values($params) as $i => $v) {
        $type = is_int($v) || is_bool($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $st->bindValue($i + 1, is_bool($v) ? (int) $v : $v, $type);
    }
    $st->execute();
    return $st;
}

function lignes(string $sql, array $params = []): array
{
    return requete($sql, $params)->fetchAll();
}

function ligne(string $sql, array $params = []): ?array
{
    $r = requete($sql, $params)->fetch();
    return $r === false ? null : $r;
}

/** Première colonne de toutes les lignes. */
function colonne(string $sql, array $params = []): array
{
    return requete($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
}

/** @return mixed */
function valeur(string $sql, array $params = [])
{
    $r = requete($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

function inserer(string $table, array $valeurs): int
{
    $cols = '`' . implode('`, `', array_keys($valeurs)) . '`';
    requete("INSERT INTO `$table` ($cols) VALUES (" . marqueurs(count($valeurs)) . ')', array_values($valeurs));
    return (int) db()->lastInsertId();
}

/** « ?, ?, ? » pour une clause IN ou VALUES. */
function marqueurs(int $n): string
{
    return implode(', ', array_fill(0, $n, '?'));
}

/**
 * Exécute une fonction dans une transaction : tout est validé, ou rien.
 * @return mixed
 */
function transaction(callable $f)
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $f();
    }
    $pdo->beginTransaction();
    try {
        $r = $f();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Insertion par lots (limités en nombre de lignes et en taille). */
class InsertionParLots
{
    /** @var string */
    private $debut;
    /** @var int */
    private $nbCols;
    /** @var array */
    private $params = [];
    /** @var int */
    private $nb = 0;
    /** @var int */
    private $octets = 0;
    /** @var string */
    private $fin;

    public function __construct(string $table, array $colonnes, string $fin = '')
    {
        $this->debut = "INSERT INTO `$table` (`" . implode('`, `', $colonnes) . '`) VALUES ';
        $this->nbCols = count($colonnes);
        $this->fin = $fin;
    }

    public function ajouter(array $valeurs): void
    {
        foreach ($valeurs as $v) {
            $this->params[] = $v;
            $this->octets += is_string($v) ? strlen($v) : 8;
        }
        $this->nb++;
        if ($this->nb >= 500 || $this->octets > 1000000) {
            $this->vider();
        }
    }

    public function vider(): void
    {
        if ($this->nb === 0) {
            return;
        }
        $groupe = '(' . marqueurs($this->nbCols) . ')';
        requete($this->debut . implode(', ', array_fill(0, $this->nb, $groupe)) . $this->fin, $this->params);
        $this->params = [];
        $this->nb = 0;
        $this->octets = 0;
    }
}

/** Date technique : toujours en UTC, comme dans les données existantes. */
function maintenant(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** « 2026-10-01 08:30:00 » → « 2026-10-01T08:30:00 ». */
function iso(?string $dt): ?string
{
    return $dt === null ? null : str_replace(' ', 'T', $dt);
}

function iso_minutes(?string $dt): ?string
{
    return $dt === null ? null : substr(str_replace(' ', 'T', $dt), 0, 16);
}

/** @return mixed */
function lire_json(?string $v)
{
    return $v === null ? null : json_decode($v, true);
}

/** Objet JSON, même vide : {} et jamais []. */
function objet_json(array $v): string
{
    return $v === [] ? '{}' : json((object) $v);
}
