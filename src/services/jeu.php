<?php
/**
 * Jeu de données d'une source pour un mois : liste des colonnes et lignes
 * {colonne: valeur}. Seules les colonnes qui servent à un calcul sont gardées
 * en mémoire (les fichiers réels en ont jusqu'à 300).
 */
declare(strict_types=1);

class Jeu
{
    /** @var string[] toutes les colonnes du fichier */
    public $colonnes = [];
    /** @var array[] */
    public $lignes = [];

    public function vide(): bool
    {
        return !$this->lignes;
    }

    public function a(string $colonne): bool
    {
        return in_array($colonne, $this->colonnes, true);
    }

    /** Même jeu, limité aux lignes acceptées par la fonction. */
    public function filtrer(callable $garder): Jeu
    {
        $j = new Jeu();
        $j->colonnes = $this->colonnes;
        $j->lignes = array_filter($this->lignes, $garder);
        return $j;
    }

    /** Valeurs d'une colonne, null pour les cellules vides. */
    public function valeurs(string $colonne): array
    {
        $r = [];
        foreach ($this->lignes as $l) {
            $r[] = $l[$colonne] ?? null;
        }
        return $r;
    }

    /** Première colonne présente parmi celles proposées. */
    public function parmi(string ...$noms): ?string
    {
        foreach ($noms as $n) {
            if ($this->a($n)) {
                return $n;
            }
        }
        return null;
    }

    /** Première colonne acceptée par la fonction. */
    public function chercher(callable $test): ?string
    {
        foreach ($this->colonnes as $c) {
            if ($test($c)) {
                return $c;
            }
        }
        return null;
    }
}

/** Nom de colonne réduit aux lettres et chiffres : « Délai jour décimal » → « delaijourdecimal ». */
function cle_colonne(string $s): string
{
    static $cache = [];
    if (!isset($cache[$s])) {
        if (count($cache) > 20000) {
            $cache = [];
        }
        $cache[$s] = strtolower(preg_replace('/[^A-Za-z0-9]/', '', sans_accents($s)));
    }
    return $cache[$s];
}

/** Colonnes utilisées par au moins un calcul. En cas de nouvel indicateur, compléter cette liste. */
function colonne_utile(string $c): bool
{
    return preg_match('/departement|postal|zone|rang|grpstatutcrinstall|^type|typeco|typecmd|scoreclient|^statut$'
        . '|terminee|nbnotation|q25|delaireception|categor|delai|audit|penalite|montant|incoherentes|^nombre$|^total$'
        . '|^true$|^vrai$|rdv|motif|motf|cltr|ctlr|cloture|^mois$/', cle_colonne($c)) === 1;
}

/** Données d'une source pour un mois. */
function charger_jeu(string $slot, string $mois): Jeu
{
    $j = new Jeu();
    $connues = [];
    $utiles = [];
    foreach (parcourir_lignes('source_slot = ? AND period = ?', [$slot, $mois]) as $l) {
        $r = json_decode($l['row_data'], true);
        foreach (array_diff_key($r, $connues) as $c => $_) {
            $connues[$c] = true;
            $j->colonnes[] = (string) $c;
            if (colonne_utile((string) $c)) {
                $utiles[$c] = true;
            }
        }
        $j->lignes[] = array_intersect_key($r, $utiles);
    }
    return $j;
}

function jeu_depuis_tableau(Tableau $t): Jeu
{
    $j = new Jeu();
    $j->colonnes = $t->colonnes;
    $utiles = array_filter($t->colonnes, 'colonne_utile');
    foreach ($t->lignes() as $l) {
        $r = [];
        foreach ($utiles as $i => $c) {
            if ($l[$i] !== null) {
                $r[$c] = valeur_json($l[$i]);
            }
        }
        $j->lignes[] = $r;
    }
    return $j;
}

/** « Colonnes présentes dans le fichier : ['A', 'B'] » pour les messages d'erreur. */
function colonnes_presentes(Jeu $j, int $max = 25, string $debut = 'Colonnes présentes dans le fichier : '): string
{
    $reste = count($j->colonnes) - $max;
    return $debut . "['" . implode("', '", array_slice($j->colonnes, 0, $max)) . "']"
        . ($reste > 0 ? ", … (+$reste autres)" : '');
}

function exiger_colonnes(Jeu $j, string $fichier, string ...$noms): void
{
    $absentes = array_values(array_filter($noms, function ($n) use ($j) {
        return !$j->a($n);
    }));
    if ($absentes) {
        throw new ErreurMetier("Colonnes manquantes dans $fichier : ['" . implode("', '", $absentes) . "']. "
            . colonnes_presentes($j));
    }
}

/** Nombre, y compris au format français (« 1,23 », « 12,5% ») ; null sinon. @param mixed $v */
function nombre_fr($v): ?float
{
    if (is_int($v) || is_float($v)) {
        return (float) $v;
    }
    return is_string($v) ? decimal(str_replace(['%', ','], ['', '.'], $v)) : null;
}

/** @param mixed $v */
function vaut($v, int $n): bool
{
    return (is_int($v) || is_float($v) || is_bool($v)) && $v == $n;
}

/** Garde les lignes des départements choisis (null = tous), sur la première colonne trouvée. */
function filtrer_departements(Jeu $j, ?array $depts, string ...$colonnes): Jeu
{
    $c = $depts ? $j->parmi(...$colonnes) : null;
    if ($c === null) {
        return $j;
    }
    return $j->filtrer(function ($l) use ($c, $depts) {
        $n = decimal($l[$c] ?? null);
        return $n !== null && floor($n) === $n && in_array((int) $n, $depts, true);
    });
}

/** Retire les lignes de total (département non numérique) des fichiers déjà agrégés. */
function sans_totaux(Jeu $j): Jeu
{
    $c = $j->parmi('Département', 'Departement', 'Code Departement');
    return $c === null ? $j : $j->filtrer(function ($l) use ($c) {
        return decimal($l[$c] ?? null) !== null;
    });
}

/** Valeurs numériques d'une colonne, cellules vides exclues. @return float[] */
function nombres(Jeu $j, string $colonne): array
{
    $r = [];
    foreach ($j->lignes as $l) {
        $n = nombre_fr($l[$colonne] ?? null);
        if ($n !== null) {
            $r[] = $n;
        }
    }
    return $r;
}

/** Départements gérés présents dans un jeu. @return int[] */
function departements_du_jeu(Jeu $j): array
{
    $c = $j->parmi('Code Departement', 'Departement', 'Département', 'Code département');
    $cp = $c === null ? $j->chercher(function ($n) {
        return mb_strtolower(trim($n)) === 'code postal';
    }) : null;
    $r = [];
    foreach ($c === null && $cp === null ? [] : $j->lignes as $l) {
        $d = $c !== null ? entier($l[$c] ?? null) : dept_depuis_cp($l[$cp] ?? null);
        if ($d !== null && isset(DEPARTEMENTS[$d])) {
            $r[$d] = $d;
        }
    }
    return $r;
}
