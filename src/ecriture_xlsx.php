<?php
/** Écriture de classeurs Excel (.xlsx) sans bibliothèque : valeurs, styles, fusions, mise en page. */
declare(strict_types=1);

function lettre_colonne(int $n): string
{
    $s = '';
    for (; $n > 0; $n = intdiv($n - 1, 26)) {
        $s = chr(65 + ($n - 1) % 26) . $s;
    }
    return $s;
}

function numero_colonne(string $lettres): int
{
    $n = 0;
    foreach (str_split($lettres) as $c) {
        $n = $n * 26 + ord($c) - 64;
    }
    return $n;
}

/** Texte sûr dans un fichier XML (sans caractères de contrôle interdits). */
function xml(string $s): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
}

class FeuilleXlsx
{
    /** @var string */
    public $titre;
    /** @var array [ligne][colonne] => [valeur, style] */
    public $cellules = [];
    /** @var string[] */
    public $fusions = [];
    /** @var array lettre => largeur */
    public $largeurs = [];
    /** @var array ligne => hauteur */
    public $hauteurs = [];
    /** @var string|null première cellule non figée, par ex. « E3 » */
    public $volets = null;
    /** @var bool impression en paysage, sur une page */
    public $paysage = false;
    /** @var ClasseurXlsx */
    private $classeur;

    public function __construct(ClasseurXlsx $classeur, string $titre)
    {
        $this->classeur = $classeur;
        $this->titre = $titre;
    }

    /**
     * Écrit une cellule encadrée, ou une plage fusionnée (« B3:D3 »).
     * Style : fond, gras, format, gauche, couleur, taille.
     * @param mixed $valeur
     */
    public function ecrire(string $plage, $valeur = null, array $style = []): void
    {
        $id = $this->classeur->style($style);
        $bouts = explode(':', $plage);
        [$c1, $l1] = $this->position($bouts[0]);
        [$c2, $l2] = $this->position($bouts[1] ?? $bouts[0]);
        for ($l = $l1; $l <= $l2; $l++) {
            for ($c = $c1; $c <= $c2; $c++) {
                $this->cellules[$l][$c] = [$l === $l1 && $c === $c1 ? $valeur : null, $id];
            }
        }
        if ($l1 !== $l2 || $c1 !== $c2) {
            $this->fusions[] = $plage;
        }
    }

    private function position(string $ref): array
    {
        preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
        return [numero_colonne($m[1]), (int) $m[2]];
    }

    public function xml(): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        if ($this->paysage) {
            $x .= '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>';
        }
        $x .= '<sheetViews><sheetView workbookViewId="0">';
        if ($this->volets !== null) {
            [$c, $l] = $this->position($this->volets);
            $zone = $c > 1 && $l > 1 ? 'bottomRight' : ($c > 1 ? 'topRight' : 'bottomLeft');
            $x .= '<pane' . ($c > 1 ? ' xSplit="' . ($c - 1) . '"' : '') . ($l > 1 ? ' ySplit="' . ($l - 1) . '"' : '')
                . " topLeftCell=\"{$this->volets}\" activePane=\"$zone\" state=\"frozen\"/>";
        }
        $x .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';
        if ($this->largeurs) {
            $x .= '<cols>';
            foreach ($this->largeurs as $lettre => $w) {
                $n = numero_colonne($lettre);
                $x .= "<col min=\"$n\" max=\"$n\" width=\"$w\" customWidth=\"1\"/>";
            }
            $x .= '</cols>';
        }
        $x .= '<sheetData>';
        ksort($this->cellules);
        foreach ($this->cellules as $l => $cols) {
            ksort($cols);
            $x .= "<row r=\"$l\"" . (isset($this->hauteurs[$l]) ? " ht=\"{$this->hauteurs[$l]}\" customHeight=\"1\"" : '') . '>';
            foreach ($cols as $c => [$v, $s]) {
                $ref = lettre_colonne($c) . $l;
                if ($v === null) {
                    $x .= "<c r=\"$ref\" s=\"$s\"/>";
                } elseif (is_string($v)) {
                    $x .= "<c r=\"$ref\" s=\"$s\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . xml($v) . '</t></is></c>';
                } else {
                    $x .= "<c r=\"$ref\" s=\"$s\"><v>" . json_encode($v) . '</v></c>';
                }
            }
            $x .= '</row>';
        }
        $x .= '</sheetData>';
        if ($this->fusions) {
            $x .= '<mergeCells count="' . count($this->fusions) . '"><mergeCell ref="'
                . implode('"/><mergeCell ref="', $this->fusions) . '"/></mergeCells>';
        }
        if ($this->paysage) {
            $x .= '<printOptions horizontalCentered="1"/>'
                . '<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.3" footer="0.3"/>'
                . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="1"/>';
        }
        return $x . '</worksheet>';
    }
}

class ClasseurXlsx
{
    /** @var FeuilleXlsx[] */
    private $feuilles = [];
    private $polices = [];
    private $fonds = ['<fill><patternFill patternType="none"/></fill>' => 0, '<fill><patternFill patternType="gray125"/></fill>' => 1];
    private $formats = [];
    private $styles = [];

    public function feuille(string $titre): FeuilleXlsx
    {
        return $this->feuilles[] = new FeuilleXlsx($this, $titre);
    }

    private function numero(array &$liste, string $xml, int $debut = 0): int
    {
        if (!isset($liste[$xml])) {
            $liste[$xml] = $debut + count($liste);
        }
        return $liste[$xml];
    }

    /** Numéro du style (1 = premier style utilisé, 0 = style par défaut). */
    public function style(array $s): int
    {
        $police = $this->numero($this->polices, '<font>' . (empty($s['gras']) ? '' : '<b/>') . '<sz val="' . ($s['taille'] ?? 10)
            . '"/><color rgb="FF' . ($s['couleur'] ?? '000000') . '"/><name val="Calibri"/></font>', 1);
        $fond = isset($s['fond']) ? $this->numero($this->fonds, '<fill><patternFill patternType="solid"><fgColor rgb="FF'
            . $s['fond'] . '"/><bgColor indexed="64"/></patternFill></fill>') : 0;
        $format = isset($s['format']) ? $this->numero($this->formats, $s['format'], 164) : 0;
        $h = empty($s['gauche']) ? 'center' : 'left';
        return $this->numero($this->styles, "<xf numFmtId=\"$format\" fontId=\"$police\" fillId=\"$fond\" borderId=\"1\" xfId=\"0\""
            . ' applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            . "<alignment horizontal=\"$h\" vertical=\"center\" wrapText=\"1\"/></xf>", 1);
    }

    private function xmlStyles(): string
    {
        $formats = '';
        foreach ($this->formats as $code => $id) {
            $formats .= "<numFmt numFmtId=\"$id\" formatCode=\"" . xml((string) $code) . '"/>';
        }
        $bord = '';
        foreach (['left', 'right', 'top', 'bottom'] as $cote) {
            $bord .= "<$cote style=\"thin\"><color rgb=\"FF000000\"/></$cote>";
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . ($formats ? '<numFmts count="' . count($this->formats) . "\">$formats</numFmts>" : '')
            . '<fonts count="' . (count($this->polices) + 1) . '"><font><sz val="11"/><name val="Calibri"/></font>'
            . implode('', array_keys($this->polices)) . '</fonts>'
            . '<fills count="' . count($this->fonds) . '">' . implode('', array_keys($this->fonds)) . '</fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . "<border>$bord<diagonal/></border></borders>"
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . (count($this->styles) + 1) . '"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . implode('', array_keys($this->styles)) . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    /** Contenu binaire du fichier .xlsx. */
    public function contenu(): string
    {
        $entete = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $ct = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
        $types = $noms = $liens = '';
        $fichiers = [];
        foreach ($this->feuilles as $i => $f) {
            $n = $i + 1;
            $types .= "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"{$ct}worksheet+xml\"/>";
            $noms .= '<sheet name="' . xml($f->titre) . "\" sheetId=\"$n\" r:id=\"rId$n\"/>";
            $liens .= "<Relationship Id=\"rId$n\" Type=\"$rel/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";
            $fichiers["xl/worksheets/sheet$n.xml"] = $f->xml();
        }
        $n = count($this->feuilles) + 1;
        $pkg = 'http://schemas.openxmlformats.org/package/2006/';
        return creer_zip([
            '[Content_Types].xml' => "$entete<Types xmlns=\"{$pkg}content-types\">"
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . "<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$ct}sheet.main+xml\"/>"
                . "<Override PartName=\"/xl/styles.xml\" ContentType=\"{$ct}styles+xml\"/>$types</Types>",
            '_rels/.rels' => "$entete<Relationships xmlns=\"{$pkg}relationships\">"
                . "<Relationship Id=\"rId1\" Type=\"$rel/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => "$entete<workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\""
                . " xmlns:r=\"$rel\"><sheets>$noms</sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => "$entete<Relationships xmlns=\"{$pkg}relationships\">$liens"
                . "<Relationship Id=\"rId$n\" Type=\"$rel/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => $this->xmlStyles(),
        ] + $fichiers);
    }
}

/** @param array<string,string> $fichiers chemin => contenu */
function creer_zip(array $fichiers): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'xls');
    try {
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE);
        foreach ($fichiers as $nom => $contenu) {
            $zip->addFromString($nom, $contenu);
        }
        $zip->close();
        return (string) file_get_contents($tmp);
    } finally {
        @unlink($tmp);
    }
}
