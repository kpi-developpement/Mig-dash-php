<?php
/**
 * Lecture des fichiers Excel (.xlsx, .xlsm) et CSV, sans bibliothèque externe.
 *
 * Un Tableau se lit ligne par ligne : un fichier de plusieurs centaines de Mo
 * ne tient jamais en entier en mémoire. Les types de colonnes suivent les
 * règles de l'application d'origine (pandas) : une colonne entièrement
 * numérique devient numérique, décimale si elle contient des cellules vides.
 *
 * Dans les lignes, une cellule vide vaut null et une date Excel est une chaîne
 * marquée « \0D2026-10-01 08:30:00 » (voir texte(), est_date(), lire_date()).
 */
declare(strict_types=1);

const VALEURS_VIDES = [
    '' => 1, '#N/A' => 1, '#N/A N/A' => 1, '#NA' => 1, '-1.#IND' => 1, '-1.#QNAN' => 1, '-NaN' => 1,
    '-nan' => 1, '1.#IND' => 1, '1.#QNAN' => 1, '<NA>' => 1, 'N/A' => 1, 'NA' => 1, 'NULL' => 1,
    'NaN' => 1, 'None' => 1, 'n/a' => 1, 'nan' => 1, 'null' => 1,
];
const BOOLEENS = ['True' => true, 'TRUE' => true, 'true' => true, 'False' => false, 'FALSE' => false, 'false' => false];

class Tableau
{
    /** @var string[] noms de colonnes, dans l'ordre du fichier */
    public $colonnes = [];
    /** @var int nombre de lignes de données */
    public $nb = 0;
    /** @var resource */
    private $tampon;
    /** @var array statistiques de type par colonne */
    private $stats = [];
    /** @var string[]|null */
    private $types = null;
    /** @var bool */
    private $csv;

    public function __construct(array $entetes, bool $csv)
    {
        $this->csv = $csv;
        $this->colonnes = self::nommer($entetes);
        foreach ($this->colonnes as $i => $_) {
            $this->stats[$i] = ['vide' => false, 'entier' => false, 'decimal' => false, 'bool' => false,
                'autre' => false, 'geant' => false, 'cellule' => false];
        }
        $this->tampon = fopen('php://temp/maxmemory:33554432', 'w+b');
    }

    /** En-têtes vides → « Unnamed: 3 », doublons → « Nom.1 ». */
    private static function nommer(array $entetes): array
    {
        $noms = [];
        $vus = [];
        foreach (array_values($entetes) as $i => $e) {
            $nom = $e === null || $e === '' ? "Unnamed: $i" : (is_bool($e) ? ($e ? 'true' : 'false') : texte($e));
            $base = is_bool($e) ? ($e ? 'True' : 'False') : $nom;
            $cle = $nom;
            while (isset($vus["c$cle"])) {
                $cle = $base . '.' . $vus["c$nom"]++;
            }
            $vus["c$cle"] = 1;
            $noms[] = $cle;
        }
        return $noms;
    }

    public function ajouter(array $valeurs): void
    {
        foreach ($this->colonnes as $i => $_) {
            $v = $valeurs[$i] ?? null;
            if ($v === null || (is_string($v) && isset(VALEURS_VIDES[$v]))) {
                $valeurs[$i] = null;
                $this->stats[$i]['vide'] = true;
                continue;
            }
            $s = &$this->stats[$i];
            if ($s['autre']) {
                continue;
            }
            if (is_int($v)) {
                $s['entier'] = true;
            } elseif (is_float($v)) {
                $s['decimal'] = true;
            } elseif (is_bool($v) || isset(BOOLEENS[$v])) {
                $s['bool'] = true;
                $s['cellule'] = $s['cellule'] || is_bool($v);
            } elseif (preg_match('/^\s*[+-]?\d+\s*$/', $v)) {
                $s['entier'] = true;
                if (strlen($v) > 18 && (string) (int) $v !== ltrim(trim($v), '+')) {
                    $s['geant'] = true;
                }
            } elseif (is_numeric(trim($v)) || preg_match('/^\s*[+-]?(inf|infinity)\s*$/i', $v)) {
                $s['decimal'] = true;
            } else {
                $s['autre'] = true;
            }
            unset($s);
        }
        $brut = serialize($valeurs);
        fwrite($this->tampon, pack('V', strlen($brut)) . $brut);
        $this->nb++;
    }

    private function types(): array
    {
        if ($this->types === null) {
            $this->types = [];
            foreach ($this->stats as $i => $s) {
                $num = $s['entier'] || $s['decimal'];
                if ($s['autre'] || ($s['bool'] && $num)) {
                    $t = 'brut';
                } elseif ($s['bool']) {
                    // Cases VRAI/FAUX d'Excel avec cellules vides : 1.0 / 0.0, comme à l'origine.
                    $t = $s['cellule'] && $s['vide'] ? 'decimal' : 'bool';
                } elseif (!$num) {
                    $t = 'brut';
                } elseif ($s['decimal']) {
                    $t = 'decimal';
                } elseif ($s['geant']) {
                    $t = $this->csv ? 'brut' : 'decimal';
                } else {
                    $t = $s['vide'] ? 'decimal' : 'entier';
                }
                $this->types[$i] = $t;
            }
        }
        return $this->types;
    }

    /** Parcourt les lignes : tableaux indexés comme $colonnes. */
    public function lignes(): Generator
    {
        $types = array_filter($this->types(), function ($t) {
            return $t !== 'brut';
        });
        rewind($this->tampon);
        for ($n = 0; $n < $this->nb; $n++) {
            $taille = unpack('V', fread($this->tampon, 4))[1];
            $brut = '';
            while (strlen($brut) < $taille) {
                $brut .= fread($this->tampon, $taille - strlen($brut));
            }
            $l = unserialize($brut, ['allowed_classes' => false]);
            foreach ($types as $i => $t) {
                $v = $l[$i];
                if ($v === null) {
                    continue;
                }
                if ($t === 'entier') {
                    $l[$i] = is_int($v) ? $v : (int) trim($v);
                } elseif ($t === 'decimal') {
                    $l[$i] = is_string($v) ? self::versDecimal($v) : (float) $v;
                } elseif (is_string($v)) {
                    $l[$i] = BOOLEENS[$v];
                }
            }
            yield $l;
        }
        fseek($this->tampon, 0, SEEK_END);
    }

    private static function versDecimal(string $v): float
    {
        if (isset(BOOLEENS[$v])) {
            return BOOLEENS[$v] ? 1.0 : 0.0;
        }
        $v = trim($v);
        return stripos($v, 'inf') === false ? (float) $v : ($v[0] === '-' ? -INF : INF);
    }

    /** Position d'une colonne (nom exact), ou null. */
    public function position(string $nom): ?int
    {
        $i = array_search($nom, $this->colonnes, true);
        return $i === false ? null : $i;
    }

    /** Première colonne dont le nom normalisé est celui demandé. */
    public function positionNormalisee(string $nom): ?int
    {
        $cible = normaliser($nom);
        foreach ($this->colonnes as $i => $c) {
            if (normaliser($c) === $cible) {
                return $i;
            }
        }
        return null;
    }
}

/**
 * Lit un fichier Excel ou CSV déposé sur le disque.
 * Classeur à plusieurs feuilles : feuille portant un des noms attendus, sinon la plus grande.
 */
function lire_fichier(string $chemin, array $feuilles = []): Tableau
{
    $f = fopen($chemin, 'rb');
    $debut = fread($f, 4);
    fclose($f);
    if (substr($debut, 0, 2) === 'PK') {
        return (new LecteurXlsx($chemin))->lire($feuilles);
    }
    $malForme = null;
    foreach ([';', ','] as $sep) {
        try {
            $t = lire_csv($chemin, $sep);
            if ($t !== null) {
                return $t;
            }
        } catch (ErreurMetier $e) {
            $malForme = $malForme ?: $e;
        }
    }
    throw $malForme ?: new ErreurMetier('Impossible de parser le fichier (ni xlsx, ni csv valide)');
}

/** @return Tableau|null null si le séparateur ne convient pas. */
function lire_csv(string $chemin, string $sep): ?Tableau
{
    $f = fopen($chemin, 'rb');
    if (fread($f, 3) !== "\xEF\xBB\xBF") {
        rewind($f);
    }
    $t = null;
    $attendu = 0;
    while (($champs = ligne_csv($f, $sep)) !== null) {
        if ($champs === []) {
            continue; // ligne vide
        }
        if ($t === null) {
            if (count($champs) < 2) {
                return null;
            }
            $t = new Tableau($champs, true);
            $attendu = count($champs);
            continue;
        }
        if (count($champs) > $attendu) {
            if ($t->nb === 0) {
                throw new ErreurMetier('CSV mal formé : certaines lignes contiennent plus de '
                    . "champs que l'en-tête ($attendu colonnes). Une valeur contient probablement le "
                    . "séparateur « $sep » sans guillemets.");
            }
            return null;
        }
        $t->ajouter($champs);
    }
    fclose($f);
    return $t;
}

/**
 * Lit un enregistrement CSV (guillemets, retours à la ligne entre guillemets).
 * @param resource $f
 * @return string[]|null null en fin de fichier, [] pour une ligne vide
 */
function ligne_csv($f, string $sep): ?array
{
    $l = fgets($f);
    if ($l === false) {
        return null;
    }
    if (!preg_match('//u', $l)) {
        throw new ErreurMetier('Impossible de parser le fichier (ni xlsx, ni csv valide)');
    }
    // Les exports BI écrivent des intervalles « [7J;13J] » sans guillemets :
    // le « ; » interne n'est pas un séparateur.
    if ($sep === ';' && strpbrk($l, '[]') !== false) {
        $l = preg_replace('/(^|;)([\[\]][^;"\[\]\r\n]{1,20};[^;"\[\]\r\n]{1,20}[\[\]])(?=;|\r?$)/m', '$1"$2"', $l);
    }
    if (strpos($l, '"') === false) {
        $l = rtrim($l, "\r\n");
        return trim($l) === '' ? [] : explode($sep, $l);
    }
    $champs = [];
    $i = 0;
    while (true) {
        $champ = '';
        if (isset($l[$i]) && $l[$i] === '"') {
            $i++;
            while (true) {
                $fin = strpos($l, '"', $i);
                if ($fin === false) {
                    $champ .= substr($l, $i);
                    $l = fgets($f);
                    $i = 0;
                    if ($l === false) {
                        $champs[] = $champ;
                        return $champs;
                    }
                    continue;
                }
                $champ .= substr($l, $i, $fin - $i);
                $i = $fin + 1;
                if (isset($l[$i]) && $l[$i] === '"') {
                    $champ .= '"';
                    $i++;
                    continue;
                }
                break;
            }
        }
        $n = strcspn($l, $sep . "\r\n", $i);
        $champs[] = $champ . substr($l, $i, $n);
        $i += $n;
        if (!isset($l[$i]) || $l[$i] !== $sep) {
            return $champs;
        }
        $i++;
    }
}

class LecteurXlsx
{
    /** @var ZipArchive */
    private $zip;
    /** @var string */
    private $chemin;
    /** @var string[] */
    private $partagees = [];
    /** @var array<int,bool> style → est une date */
    private $stylesDate = [];
    /** @var bool */
    private $date1904 = false;

    public function __construct(string $chemin)
    {
        $this->chemin = $chemin;
        $this->zip = new ZipArchive();
        if ($this->zip->open($chemin) !== true) {
            throw new ErreurMetier('Fichier Excel illisible (archive endommagée).');
        }
        // Contrôle de la taille décompressée : protège d'une archive anormale.
        $total = 0;
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $total += $this->zip->statIndex($i)['size'];
        }
        if ($total > env_int('MAX_XLSX_XML_MB', 3000) * 1048576) {
            throw new ErreurMetier('Fichier Excel trop volumineux une fois décompressé.');
        }
    }

    private function xml(string $nom): ?SimpleXMLElement
    {
        $brut = $this->zip->getFromName($nom);
        if ($brut === false) {
            return null;
        }
        $x = simplexml_load_string($brut, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        return $x === false ? null : $x;
    }

    /** @return array<string,string> nom de feuille → fichier interne */
    private function feuilles(): array
    {
        $wb = $this->xml('xl/workbook.xml');
        $rels = $this->xml('xl/_rels/workbook.xml.rels');
        if ($wb === null || $rels === null) {
            throw new ErreurMetier('Fichier Excel illisible (classeur absent).');
        }
        $cibles = [];
        foreach ($rels->children() as $r) {
            $c = (string) $r['Target'];
            $cibles[(string) $r['Id']] = $c[0] === '/' ? substr($c, 1) : 'xl/' . $c;
        }
        $ns = $wb->getNamespaces(true);
        $principal = $wb->children($wb->getNamespaces()[''] ?? reset($ns));
        $this->date1904 = in_array((string) ($principal->workbookPr->attributes()['date1904'] ?? ''), ['1', 'true'], true);
        $res = [];
        foreach ($principal->sheets->sheet as $s) {
            $id = '';
            foreach ($ns as $uri) {
                $id = $id ?: (string) ($s->attributes($uri)['id'] ?? '');
            }
            if (isset($cibles[$id]) && strpos($cibles[$id], 'worksheets/') !== false) {
                $res[(string) $s->attributes()['name']] = $cibles[$id];
            }
        }
        if (!$res) {
            throw new ErreurMetier('Fichier Excel sans feuille de données.');
        }
        return $res;
    }

    public function lire(array $attendues): Tableau
    {
        $feuilles = $this->feuilles();
        $cible = count($feuilles) === 1 ? reset($feuilles) : null;
        foreach ($attendues as $a) {
            foreach ($feuilles as $nom => $fichier) {
                if ($cible === null && mb_strtolower((string) $nom) === mb_strtolower($a)) {
                    $cible = $fichier;
                }
            }
        }
        if ($cible === null) {
            $max = -1;
            foreach ($feuilles as $fichier) {
                $n = $this->nbLignes($fichier);
                if ($n > $max) {
                    $max = $n;
                    $cible = $fichier;
                }
            }
        }
        $this->lirePartagees();
        $this->lireStyles();
        return $this->lireFeuille($cible);
    }

    /** Nombre de lignes annoncé par la feuille (sans la lire en entier). */
    private function nbLignes(string $fichier): int
    {
        $f = $this->zip->getStream($fichier);
        if (!$f) {
            return 0;
        }
        $debut = (string) stream_get_contents($f, 20000);
        fclose($f);
        return preg_match('/<(?:\w+:)?dimension ref="(?:\$?[A-Z]+\$?\d+:)?\$?[A-Z]+\$?(\d+)"/', $debut, $m) ? (int) $m[1] : 0;
    }

    private function lirePartagees(): void
    {
        $x = new XMLReader();
        if ($this->zip->locateName('xl/sharedStrings.xml') === false
            || !@$x->open('zip://' . $this->chemin . '#xl/sharedStrings.xml', null, LIBXML_NONET | LIBXML_PARSEHUGE)) {
            return;
        }
        $texte = '';
        $phonetique = 0;
        while ($x->read()) {
            $type = $x->nodeType;
            if ($type === XMLReader::ELEMENT) {
                if ($x->localName === 'si') {
                    $texte = '';
                    if ($x->isEmptyElement) {
                        $this->partagees[] = '';
                    }
                } elseif ($x->localName === 'rPh' && !$x->isEmptyElement) {
                    $phonetique++;
                }
            } elseif ($type === XMLReader::END_ELEMENT) {
                if ($x->localName === 'si') {
                    $this->partagees[] = self::echappements($texte);
                } elseif ($x->localName === 'rPh') {
                    $phonetique--;
                }
            } elseif (!$phonetique && ($type === XMLReader::TEXT || $type === XMLReader::CDATA
                || $type === XMLReader::SIGNIFICANT_WHITESPACE)) {
                $texte .= $x->value;
            }
        }
        $x->close();
    }

    /** Excel code certains caractères « _x000D_ ». */
    private static function echappements(string $s): string
    {
        if (strpos($s, '_x') === false) {
            return $s;
        }
        return preg_replace_callback('/_x([0-9A-Fa-f]{4})_/', function ($m) {
            $c = hexdec($m[1]);
            return $c >= 0xD800 && $c <= 0xDFFF ? $m[0] : mb_chr((int) $c, 'UTF-8');
        }, $s);
    }

    private function lireStyles(): void
    {
        $x = $this->xml('xl/styles.xml');
        if ($x === null) {
            return;
        }
        $formats = [];
        $ns = $x->getNamespaces()[''] ?? (array_values($x->getNamespaces())[0] ?? '');
        $c = $ns === '' ? $x : $x->children($ns);
        if (isset($c->numFmts)) {
            foreach ($c->numFmts->numFmt as $f) {
                $formats[(int) $f->attributes()['numFmtId']] = (string) $f->attributes()['formatCode'];
            }
        }
        if (isset($c->cellXfs)) {
            foreach ($c->cellXfs->xf as $xf) {
                $id = (int) $xf->attributes()['numFmtId'];
                if (isset($formats[$id])) {
                    // Sans les textes entre guillemets, les couleurs [Red] et les caractères échappés.
                    $code = preg_replace('/"[^"]*"|\[(?!h+\]|m+\]|s+\])[^\]]*\]|\\\\.|_.|\*./i', '', $formats[$id]);
                    $code = explode(';', $code)[0];
                    $date = preg_match('/[dmyhs]/i', $code) === 1 && stripos($code, 'general') === false;
                } else {
                    $date = ($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47);
                }
                $this->stylesDate[] = $date;
            }
        }
    }

    private function lireFeuille(string $fichier): Tableau
    {
        $f = $this->zip->getStream($fichier);
        if (!$f) {
            throw new ErreurMetier('Feuille Excel illisible.');
        }
        $tampon = '';
        $t = null;
        $largeur = 0;
        $numero = 0;
        $attente = [];      // lignes vides en attente : ignorées si rien ne les suit
        $lignes = [];       // lignes lues avant de connaître la largeur du tableau
        while (true) {
            $bloc = fread($f, 1048576);
            $tampon .= $bloc;
            $finBloc = feof($f);
            $pos = 0;
            while (preg_match('~<(?:\w+:)?row(\s[^>]*?)?(?:/>|>(.*?)</(?:\w+:)?row>)~s', $tampon, $m, PREG_OFFSET_CAPTURE, $pos)) {
                $pos = $m[0][1] + strlen($m[0][0]);
                $num = preg_match('/\br="(\d+)"/', $m[1][0] ?? '', $r) ? (int) $r[1] : $numero + 1;
                $cellules = isset($m[2]) ? $this->cellules($m[2][0]) : [];
                while (++$numero < $num) {
                    $attente[] = [];
                }
                if (!$cellules) {
                    $attente[] = [];
                    continue;
                }
                $attente[] = $cellules;
                $largeur = max($largeur, max(array_keys($cellules)) + 1);
                foreach ($attente as $l) {
                    $lignes[] = $l;
                }
                $attente = [];
            }
            if (preg_last_error() !== PREG_NO_ERROR) {
                throw new ErreurMetier('Feuille Excel illisible (ligne trop longue).');
            }
            $tampon = substr($tampon, $pos);
            if ($finBloc) {
                break;
            }
        }
        fclose($f);
        if (!$lignes) {
            return new Tableau([], false);
        }
        $entetes = [];
        for ($i = 0; $i < $largeur; $i++) {
            $entetes[] = $lignes[0][$i] ?? null;
        }
        $t = new Tableau($entetes, false);
        foreach ($lignes as $n => $l) {
            if ($n > 0) {
                $complet = [];
                for ($i = 0; $i < $largeur; $i++) {
                    $complet[] = $l[$i] ?? null;
                }
                $t->ajouter($complet);
            }
            $lignes[$n] = null;
        }
        return $t;
    }

    /** @return array<int,mixed> cellules non vides d'une ligne, par numéro de colonne */
    private function cellules(string $xml): array
    {
        $res = [];
        $col = -1;
        preg_match_all('~<(?:\w+:)?c(\s[^>]*?)?(?:/>|>(.*?)</(?:\w+:)?c>)~s', $xml, $mm, PREG_SET_ORDER);
        foreach ($mm as $m) {
            $attr = $m[1] ?? '';
            $col++;
            if (preg_match('/\br="([A-Z]+)\d+"/', $attr, $r)) {
                $col = 0;
                for ($k = 0, $n = strlen($r[1]); $k < $n; $k++) {
                    $col = $col * 26 + ord($r[1][$k]) - 64;
                }
                $col--;
            }
            if (!isset($m[2]) || $m[2] === '') {
                continue;
            }
            $type = preg_match('/\bt="(\w+)"/', $attr, $r) ? $r[1] : 'n';
            if ($type === 'inlineStr') {
                preg_match_all('~<(?:\w+:)?t(?:\s[^>]*)?>(.*?)</(?:\w+:)?t>~s', $m[2], $tt);
                $v = self::echappements(self::entites(implode('', $tt[1])));
            } else {
                if (!preg_match('~<(?:\w+:)?v(?:\s[^>]*)?>(.*?)</(?:\w+:)?v>~s', $m[2], $vv)) {
                    continue;
                }
                $v = $vv[1];
                if ($type === 's') {
                    $v = $this->partagees[(int) $v] ?? '';
                } elseif ($type === 'b') {
                    $v = $v === '1' || $v === 'true';
                } elseif ($type === 'str') {
                    $v = self::echappements(self::entites($v));
                } elseif ($type === 'e') {
                    $v = null;
                } elseif ($type === 'd') {
                    $d = lire_date(self::entites($v));
                    $v = $d === null ? self::entites($v) : "\0D" . $d;
                } elseif (is_numeric($v)) {
                    $n = (float) $v;
                    $style = preg_match('/\bs="(\d+)"/', $attr, $r) ? (int) $r[1] : 0;
                    if (!empty($this->stylesDate[$style])) {
                        $v = $this->date($n);
                    } else {
                        $v = floor($n) === $n && abs($n) < 9.0e18 ? (int) $n : $n;
                    }
                }
            }
            if ($v !== null && $v !== '') {
                $res[$col] = $v;
            }
        }
        return $res;
    }

    private function date(float $n): string
    {
        if ($n < 1 && $n >= 0) {
            return gmdate('H:i:s', (int) round($n * 86400)); // heure seule
        }
        return "\0D" . date_excel($this->date1904 ? $n + 1462 : ($n < 60 ? $n + 1 : $n));
    }

    private static function entites(string $s): string
    {
        return strpos($s, '&') === false ? $s : html_entity_decode($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
