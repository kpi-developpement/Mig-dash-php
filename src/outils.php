<?php
/** Nombres, textes et dates : mêmes règles que l'application d'origine (Python / pandas). */
declare(strict_types=1);

/**
 * Arrondi sur la valeur binaire exacte. Le round() de PHP « corrige » la valeur
 * avant d'arrondir (2.675 → 2.68 au lieu de 2.67) : ne pas l'utiliser pour les primes.
 */
function arrondi(float $v, int $decimales = 2): float
{
    return (float) sprintf("%.{$decimales}F", $v) + 0.0;
}

/** Quantile avec interpolation linéaire. @param array<int|float> $valeurs */
function quantile(array $valeurs, float $q): float
{
    sort($valeurs, SORT_NUMERIC);
    $p = (count($valeurs) - 1) * $q;
    $bas = (int) floor($p);
    $haut = min($bas + 1, count($valeurs) - 1);
    return $valeurs[$bas] + ($valeurs[$haut] - $valeurs[$bas]) * ($p - $bas);
}

/** Texte sans accents (décomposition Unicode puis suppression de ce qui n'est pas ASCII). */
function sans_accents(string $s): string
{
    if (preg_match('/^[\x00-\x7F]*$/', $s)) {
        return $s;
    }
    if (class_exists('Normalizer')) {
        $n = Normalizer::normalize($s, Normalizer::FORM_KD);
        if ($n !== false) {
            $s = $n;
        }
    } else {
        $s = strtr($s, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ç' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ù' => 'u', 'ú' => 'u',
            'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y',
            'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Ç' => 'C',
            'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'Ñ' => 'N', 'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ù' => 'U', 'Ú' => 'U',
            'Û' => 'U', 'Ü' => 'U', 'Ý' => 'Y',
            "\u{00A0}" => ' ', "\u{202F}" => ' ', "\u{2009}" => ' ',
        ]);
    }
    return preg_replace('/[^\x00-\x7F]+/', '', $s);
}

/** Minuscules, sans accents, espaces simples : comparaison de noms de fichiers et de colonnes. */
function normaliser(string $s): string
{
    static $cache = [];
    if (isset($cache[$s])) {
        return $cache[$s];
    }
    $r = trim(preg_replace('/\s+/', ' ', strtolower(sans_accents($s))));
    if (count($cache) < 20000) {
        $cache[$s] = $r;
    }
    return $r;
}

/** Supprime les espaces de début et de fin, y compris insécables. */
function rogner(string $s): string
{
    $r = preg_replace('/^[\s\x{00A0}\x{2000}-\x{200A}\x{202F}\x{3000}]+|[\s\x{00A0}\x{2000}-\x{200A}\x{202F}\x{3000}]+$/u', '', $s);
    return $r === null ? trim($s) : $r;
}

/** Représentation texte d'un nombre décimal : 75.0 → « 75.0 ». */
function texte_nombre(float $v): string
{
    if (is_nan($v)) {
        return 'nan';
    }
    if (is_infinite($v)) {
        return $v > 0 ? 'inf' : '-inf';
    }
    $s = json_encode($v, JSON_PRESERVE_ZERO_FRACTION);
    if (preg_match('/^(-?[\d.]+?)(?:\.0)?e([+-])(\d+)$/', $s, $m)) {
        $exp = $m[2] . str_pad($m[3], 2, '0', STR_PAD_LEFT);
        $s = $m[1] . 'e' . $exp;
    }
    return $s;
}

/**
 * Valeur de cellule en texte. Les dates sont marquées « \0D » dans les
 * lecteurs de fichiers (voir lecture_fichiers.php) ; la marque est retirée ici.
 * @param mixed $v
 */
function texte($v): string
{
    if (is_string($v)) {
        return isset($v[1]) && $v[0] === "\0" ? substr($v, 2) : $v;
    }
    if (is_float($v)) {
        return texte_nombre($v);
    }
    if (is_bool($v)) {
        return $v ? 'True' : 'False';
    }
    return $v === null ? 'None' : (string) $v;
}

/** @param mixed $v */
function texte_ou_null($v): ?string
{
    if ($v === null) {
        return null;
    }
    $s = rogner(texte($v));
    return $s === '' ? null : $s;
}

/** Nombre décimal, ou null si la valeur n'en est pas un. @param mixed $v */
function decimal($v): ?float
{
    if (is_int($v) || is_float($v)) {
        return is_float($v) && is_nan($v) ? null : (float) $v;
    }
    if (is_bool($v)) {
        return $v ? 1.0 : 0.0;
    }
    if (is_string($v)) {
        $s = trim($v);
        if (preg_match('/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?$/', $s)) {
            return (float) $s;
        }
    }
    return null;
}

/** Entier (partie entière), ou null. @param mixed $v */
function entier($v): ?int
{
    if (is_int($v)) {
        return $v;
    }
    $f = decimal($v);
    return $f === null || is_infinite($f) || abs($f) > 9.0e18 ? null : (int) $f;
}

/** Numéro de département depuis un code postal : 84840 → 84, 7100 → 7. @param mixed $cp */
function dept_depuis_cp($cp): ?int
{
    if ($cp === null) {
        return null;
    }
    $s = rogner(texte($cp));
    if (substr($s, -2) === '.0') {
        $s = substr($s, 0, -2);
    }
    if ($s === '' || !ctype_digit($s)) {
        return null;
    }
    if (strlen($s) === 4 && ($s[0] === '3' || $s[0] === '7')) {
        $s = '0' . $s;
    }
    return strlen($s) < 2 ? null : (int) substr($s, 0, 2);
}

function deux(int $n): string
{
    return str_pad((string) $n, 2, '0', STR_PAD_LEFT);
}

/** @param int[] $codes */
function codes_departements(array $codes): string
{
    sort($codes);
    return implode(', ', array_map('deux', $codes));
}

function est_mois(?string $p): bool
{
    return $p !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $p) === 1;
}

/** Cohorte « 2026-M6 », « 2026-M06 » ou « 2026-06 », ou date → « 2026-06 ». @param mixed $v */
function lire_mois($v): ?string
{
    if ($v === null) {
        return null;
    }
    if (est_date($v)) {
        return substr($v, 2, 7);
    }
    if (!is_string($v) || !preg_match('/^\s*(\d{4})-M?(\d{1,2})\s*$/i', $v, $m)) {
        return null;
    }
    $mois = (int) $m[2];
    return $mois >= 1 && $mois <= 12 ? $m[1] . '-' . deux($mois) : null;
}

/** Cellule Excel de type date. @param mixed $v */
function est_date($v): bool
{
    return is_string($v) && isset($v[1]) && $v[0] === "\0" && $v[1] === 'D';
}

/** Numéro de série Excel → date « AAAA-MM-JJ HH:MM:SS ». */
function date_excel(float $serie): string
{
    $secondes = (int) round(($serie - 25569) * 86400);
    return gmdate('Y-m-d H:i:s', $secondes);
}

/**
 * Lit une date écrite en texte. Sans indication contraire, « 03/10/2026 » est
 * lu mois/jour (comme l'application d'origine) et « 25/12/2026 » jour/mois.
 * @param mixed $v
 */
function lire_date($v, bool $jourDabord = false): ?string
{
    if ($v === null || is_bool($v)) {
        return null;
    }
    if (est_date($v)) {
        return substr($v, 2, 19);
    }
    if (is_int($v) || is_float($v)) {
        // Nombre brut : interprété en nanosecondes depuis 1970, comme à l'origine.
        return gmdate('Y-m-d H:i:s', (int) floor($v / 1e9));
    }
    $s = trim($v);
    $heure = '(?:[T ]+(\d{1,2}):(\d{1,2})(?::(\d{1,2})(?:[.,]\d+)?)?\s*([AaPp][Mm])?)?\s*(?:Z|UTC|[+-]\d{2}:?\d{2})?';
    if (preg_match('~^(\d{4})[-/.](\d{1,2})(?:[-/.](\d{1,2}))?' . $heure . '$~', $s, $m)) {
        [$a, $mo, $j] = [(int) $m[1], (int) $m[2], ($m[3] ?? '') === '' ? 1 : (int) $m[3]];
        $h = array_slice($m, 4);
    } elseif (preg_match('~^(\d{4})(\d{2})(\d{2})$~', $s, $m)) {
        [$a, $mo, $j, $h] = [(int) $m[1], (int) $m[2], (int) $m[3], []];
    } elseif (preg_match('~^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4}|\d{2})' . $heure . '$~', $s, $m)) {
        [$p, $q, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        if (strlen($m[3]) === 2) {
            $a += $a >= 70 ? 1900 : 2000;
        }
        [$j, $mo] = $jourDabord ? [$p, $q] : [$q, $p];
        if ($mo > 12) {
            [$j, $mo] = [$mo, $j];
        }
        $h = array_slice($m, 4);
    } elseif (preg_match('~^(\d{1,2})[- ]([A-Za-z]{3,9})\.?[- ](\d{4})' . $heure . '$~', $s, $m)
        || preg_match('~^([A-Za-z]{3,9})\.? (\d{1,2}),? (\d{4})' . $heure . '$~', $s, $m)) {
        $nom = ctype_digit($m[1]) ? $m[2] : $m[1];
        $j = (int) (ctype_digit($m[1]) ? $m[1] : $m[2]);
        $pos = strpos('janfebmaraprmayjunjulaugsepoctnovdec', strtolower(substr($nom, 0, 3)));
        if ($pos === false || $pos % 3 !== 0) {
            return null;
        }
        [$mo, $a] = [intdiv($pos, 3) + 1, (int) $m[3]];
        $h = array_slice($m, 4);
    } else {
        return null;
    }
    $hh = (int) ($h[0] ?? 0);
    $mm = (int) ($h[1] ?? 0);
    $ss = (int) ($h[2] ?? 0);
    $ap = strtolower($h[3] ?? '');
    if ($ap === 'pm' && $hh < 12) {
        $hh += 12;
    } elseif ($ap === 'am' && $hh === 12) {
        $hh = 0;
    }
    if (!checkdate($mo, $j, $a) || $hh > 23 || $mm > 59 || $ss > 59) {
        return null;
    }
    return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $a, $mo, $j, $hh, $mm, $ss);
}

/** Semaine ISO (numéro) et année ISO d'une date. @return array{0:int,1:int} */
function semaine_iso(string $date): array
{
    $t = gmmktime(12, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    return [(int) gmdate('W', $t), (int) gmdate('o', $t)];
}

function est_samedi(string $date): bool
{
    return gmdate('w', gmmktime(12, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) === '6';
}

/** Pourcentage arrondi à 2 décimales, null si le dénominateur est nul. */
function pourcentage(float $num, float $den): ?float
{
    return $den == 0.0 ? null : arrondi($num / $den * 100, 2);
}
