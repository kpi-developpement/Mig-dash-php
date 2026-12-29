<?php
/**
 * Exports Excel des trois pages Prime. Les valeurs viennent des mêmes calculs
 * que l'écran : le fichier affiche exactement les mêmes chiffres.
 */
declare(strict_types=1);

const PCT = '0.00%';
const NUM = '0.00';
const VERT_TITRE = 'A9D8B8';
const VERT_CLAIR = 'C6EFCE';
const VERT_SOMME = 'C4D79B';
const JAUNE = 'FFE699';
const BLEU_KPI = 'EEF3FA';
const BLEU_TOTAL = '0070C0';
const BLEU_BONUS = '1F4E99';

/** Pourcentage 0..100 → fraction Excel. @param mixed $v */
function fraction($v): ?float
{
    return $v === null ? null : $v / 100;
}

/** Valeur et format Excel selon l'unité. @param mixed $v */
function valeur_excel($v, string $unite): array
{
    return $v !== null && $unite === 'pct' ? [$v / 100, PCT] : [$v, NUM];
}

function secteurs(?array $depts, string $separateur = ', '): string
{
    if (!$depts) {
        return 'Tous';
    }
    sort($depts);
    return implode($separateur, array_map('deux', $depts));
}

// --------------------------------------------------------------------------
// Prime Conducteur : la maquette Excel est conservée (mise en page, formules) ;
// seules les cellules de résultats et de barèmes sont remplies.
// --------------------------------------------------------------------------
/** Barème => cellules du modèle. */
function cellules_baremes(): array
{
    $c = ['plafond' => ['valeur' => 'M2'], 'r1.bloc' => ['bonus_max' => 'I3', 'ponderation' => 'J3'],
        'secu.bloc' => ['bonus_max' => 'I12', 'ponderation' => 'J12']];
    $l = 3;
    foreach (RANG1_KPI as $b => $groupes) {
        foreach (array_keys($groupes) as $g) {
            $c["r1.$b.$g"] = ['min' => "G$l", 'max' => "H$l"];
            $l++;
        }
    }
    foreach (['migration', 'p1', 'p2', 'rang4'] as $i => $cle) {
        $l = 12 + $i;
        $c["secu.$cle"] = ['min' => "G$l", 'max' => "H$l"];
    }
    foreach ([16 => ['gem', 'satcli_ok', 'satcli_nok', 'absence', 'samedi_racc'],
        22 => ['cr_ok', 'secu_rdv', 'clients', 'delai_reception', 'audit', 'ree', 'samedi_sav'],
        30 => ['malfacons', 'audits', 'check', 'coupure', 'fraude']] as $debut => $cles) {
        foreach ($cles as $i => $cle) {
            $l = $debut + $i;
            $c[$cle] = ['min' => "G$l", 'max' => "H$l", 'bonus_max' => "I$l", 'ponderation' => "J$l"];
        }
    }
    return $c;
}

function export_prime(array $data, ?array $depts): string
{
    $s = $data['sections'];
    $meta = $data['meta'];
    $v = ['A1' => 'Secteurs :' . secteurs($depts) . ' — Mois : ' . ($meta['period'] ?? '—')];
    $unites = array_column(catalogue('prime'), 'unite', 'cle');
    foreach (cellules_baremes() as $cle => $cellules) {
        foreach ($cellules as $champ => $ref) {
            $x = $meta['parametres'][$cle][$champ] ?? null;
            if ($x !== null) {
                $pct = $champ === 'ponderation' || $champ === 'bonus_max' || ($champ !== 'valeur' && $unites[$cle] === 'pct');
                $v[$ref] = $pct ? $x / 100 : $x;
            }
        }
    }
    $l = 3;
    foreach (RANG1_KPI as $b => $groupes) {
        foreach (array_keys($groupes) as $g) {
            $c = $s['indicateur_racc_par_rang']['performance_rdv_rang1'][$b][$g] ?? [];
            $v["E$l"] = fraction($c['repartition'] ?? null);
            $v["F$l"] = fraction($c['resultat'] ?? null);
            $l++;
        }
    }
    $sav = $s['indicateur_sav'] ?? [];
    foreach ([
        'F12' => $s['indicateur_racc_global']['migration']['taux'] ?? null,
        'F13' => $s['indicateur_delai_1er_rdv']['p1']['taux'] ?? null,
        'F14' => $s['indicateur_delai_1er_rdv']['p2']['taux'] ?? null,
        'F15' => $s['indicateur_racc_par_rang']['rang4_plus']['taux'] ?? null,
        'F16' => $s['indicateur_gem_nok']['taux_transformation_gem']['taux'] ?? null,
        'F17' => $s['indicateur_satcli_ok']['satcli_ok']['taux'] ?? null,
        'F18' => $s['indicateur_satcli_nok']['satcli_nok']['taux'] ?? null,
        'F19' => $s['absence_technicien']['taux'] ?? null,
        'F20' => $s['samedi_travaille']['racc']['taux'] ?? null,
        'F22' => $sav['q25_2']['taux'] ?? null,
        'F23' => $sav['q25_4']['taux'] ?? null,
        'F24' => $sav['q25_3']['taux'] ?? null,
        'F28' => $s['samedi_travaille']['sav']['taux'] ?? null,
        'F34' => $s['fraude_pto']['taux'] ?? null,
    ] as $ref => $taux) {
        $v[$ref] = fraction($taux);
    }
    $v['F25'] = $sav['delai_reception']['p95_jours'] ?? null;
    $v['F26'] = $s['indicateur_report_rdv']['delai_audit_pm']['p90_jours'] ?? null;
    $v['F27'] = $s['indicateur_delai_ree']['delai_ree']['p90_jours'] ?? null;
    foreach (['F30' => 'malfacons', 'F31' => 'audits', 'F32' => 'check_voisinage', 'F33' => 'taux_coupure'] as $ref => $type) {
        $v[$ref] = $s['penalites'][$type]['montant'] ?? null;
    }
    return remplir_modele(RACINE . '/donnees/prime_conducteur.xlsx', $v);
}

/** Remplit des cellules de la première feuille d'un modèle ; null vide la cellule. */
function remplir_modele(string $modele, array $valeurs): string
{
    $zip = new ZipArchive();
    if ($zip->open($modele) !== true) {
        throw new RuntimeException("Modèle Excel introuvable : $modele");
    }
    $fichiers = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $fichiers[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }
    $zip->close();
    $feuille = 'xl/worksheets/sheet1.xml';
    $doc = new DOMDocument();
    $doc->loadXML($fichiers[$feuille]);
    $ns = $doc->documentElement->namespaceURI;
    foreach ($doc->getElementsByTagNameNS($ns, 'c') as $c) {
        $ref = $c->getAttribute('r');
        if (!array_key_exists($ref, $valeurs)) {
            // Résultats mémorisés des formules : retirés, Excel les recalcule à l'ouverture.
            if ($c->getElementsByTagNameNS($ns, 'f')->length) {
                foreach (iterator_to_array($c->getElementsByTagNameNS($ns, 'v')) as $x) {
                    $c->removeChild($x);
                }
                $c->removeAttribute('t');
            }
            continue;
        }
        while ($c->firstChild) {
            $c->removeChild($c->firstChild);
        }
        $c->removeAttribute('t');
        $x = $valeurs[$ref];
        unset($valeurs[$ref]);
        if (is_string($x)) {
            $c->setAttribute('t', 'inlineStr');
            $t = $doc->createElementNS($ns, 't');
            $t->appendChild($doc->createTextNode($x));
            $c->appendChild($doc->createElementNS($ns, 'is'))->appendChild($t);
        } elseif ($x !== null) {
            $c->appendChild($doc->createElementNS($ns, 'v', json_encode($x)));
        }
    }
    if ($valeurs) {
        throw new RuntimeException('Cellules absentes du modèle Excel : ' . implode(', ', array_keys($valeurs)));
    }
    $fichiers[$feuille] = $doc->saveXML();
    $calc = '<calcPr calcId="191029" fullCalcOnLoad="1" forceFullCalc="1"/>';
    $wb = preg_replace('~<calcPr[^>]*/>~', $calc, $fichiers['xl/workbook.xml'], -1, $n);
    $fichiers['xl/workbook.xml'] = $n ? $wb : str_replace('</sheets>', "</sheets>$calc", $wb);
    return creer_zip($fichiers);
}

// --------------------------------------------------------------------------
// Chef d'équipe
// --------------------------------------------------------------------------
function entetes(FeuilleXlsx $f, int $colonne, int $ligne, array $titres, string $fond): void
{
    foreach ($titres as $i => $t) {
        $f->ecrire(lettre_colonne($colonne + $i) . $ligne, $t, ['fond' => $fond, 'gras' => true]);
    }
}

/** Cellules KPI et bonus communes à toutes les lignes ; $c = première colonne (Résultat). */
function ecrire_kpi(FeuilleXlsx $f, int $l, int $c, array $r): void
{
    [$v, $format] = valeur_excel($r['resultat'], $r['unite']);
    $f->ecrire(lettre_colonne($c) . $l, $v, ['format' => $format, 'fond' => VERT_CLAIR, 'gras' => true]);
    foreach (['kpi_min', 'kpi_max'] as $i => $k) {
        [$v, $format] = valeur_excel($r[$k], $r['unite']);
        $f->ecrire(lettre_colonne($c + 1 + $i) . $l, $v, ['format' => $format, 'fond' => BLEU_KPI]);
    }
    $f->ecrire(lettre_colonne($c + 4) . $l, fraction($r['bonus']), ['format' => PCT, 'gras' => true, 'couleur' => BLEU_BONUS]);
}

function export_chef(array $d): string
{
    $classeur = new ClasseurXlsx();
    $f = $classeur->feuille("Prime Chef d'équipe");
    $f->largeurs = ['A' => 16, 'B' => 18, 'C' => 13, 'D' => 30, 'E' => 12, 'F' => 12, 'G' => 11, 'H' => 11, 'I' => 12,
        'J' => 13, 'K' => 11, 'L' => 13];
    $titre = ['fond' => VERT_TITRE, 'gras' => true];
    $f->ecrire('A1:D1', 'Secteurs : ' . secteurs($d['meta']['departements'] ?? null) . ' — Mois : '
        . ($d['meta']['period'] ?? '—'), ['gras' => true, 'gauche' => true, 'taille' => 11]);
    $f->ecrire('E1', null, $titre);
    $f->ecrire('F1:K1', 'Prime (Secteur)', $titre);
    $f->ecrire('L1', 'Plafond Prime', $titre);
    $f->ecrire('A2:D2', 'Indicateurs', $titre);
    entetes($f, 5, 2, ['Répartitions des RDV', 'Résultat', 'KPI Point MIN', 'KPI Point MAX', 'Pondération',
        'Bonus Atteint (%)', 'Montant'], VERT_TITRE);
    $f->ecrire('L2', $d['plafond'], ['gras' => true, 'couleur' => 'ED7D31', 'format' => '0']);
    $f->hauteurs[2] = 32;

    $groupes = array_column($d['groupes'], null, 'key');
    $somme = function (int $l, array $g, bool $centre = false) use ($f) {
        $s = ['fond' => VERT_SOMME, 'gras' => true];
        $f->ecrire("B$l:H$l", $g['somme_label'], $s + ['gauche' => !$centre]);
        $f->ecrire("I$l", fraction($g['ponderation']), $s + ['format' => PCT]);
        $f->ecrire("J$l", null, $s);
        $f->ecrire("K$l", $g['montant'], $s + ['format' => NUM]);
    };
    $motifs = function (int $l, array $g) use ($f, $somme): int {
        $f->ecrire("B$l:D$l", "Motif d'échec", ['fond' => JAUNE, 'gras' => true]);
        entetes($f, 5, $l, ["Nombre d'échec", 'Résultat', 'KPI Point MIN', 'KPI Point MAX', 'Pondération',
            'Bonus Atteint (%)', 'Montant'], JAUNE);
        $f->hauteurs[$l] = 30;
        foreach ($g['blocks'][0]['rows'] as $r) {
            $l++;
            $f->ecrire("B$l:D$l", $r['label'], ['gauche' => true]);
            $f->ecrire("E$l", $r['nombre'] ?: 0);
            ecrire_kpi($f, $l, 6, ['resultat' => $r['resultat'] ?? 0] + $r);
            $f->ecrire("I$l", fraction($r['ponderation']), ['format' => PCT, 'fond' => BLEU_KPI]);
            $f->ecrire("K$l", $r['montant'], ['format' => NUM]);
        }
        $somme($l + 1, $g);
        return $l + 2;
    };
    $simples = function (int $l, array $g, bool $centre) use ($f, $somme): int {
        foreach ($g['blocks'][0]['rows'] as $r) {
            $f->ecrire("B$l:D$l", $r['label'], ['gauche' => true, 'fond' => 'FFFFFF']);
            $f->ecrire("E$l");
            ecrire_kpi($f, $l, 6, $r);
            $f->ecrire("I$l", fraction($r['ponderation']), ['format' => PCT, 'gras' => true]);
            $f->ecrire("K$l", $r['montant'], ['format' => NUM]);
            $l++;
        }
        $somme($l, $g, $centre);
        return $l + 1;
    };
    $bandeau = function (int $debut, int $fin, string $texte) use ($f) {
        $f->ecrire("A$debut:A" . ($fin - 1), $texte, ['gras' => true]);
    };

    $l = 3;
    foreach ($groupes['racc']['blocks'] as $bloc) {
        $debut = $l;
        $rang1 = $bloc['key'] === 'racc_rang1';
        foreach ($bloc['rows'] as $i => $r) {
            if ($rang1 && $i % 3 === 0) {
                $f->ecrire("C$l:C" . ($l + 2), "Barème {$r['detail']['bareme']}", ['fond' => 'FFFFFF']);
            }
            $f->ecrire("D$l", "GROUPE {$r['detail']['groupe']}");
            $f->ecrire("E$l", fraction($r['repartition']), ['format' => PCT]);
            ecrire_kpi($f, $l, 6, ['resultat' => $r['resultat'] ?? 0] + $r);
            $l++;
        }
        $fin = $l - 1;
        if ($rang1) {
            $f->ecrire("B$debut:B$fin", $bloc['title'], ['fond' => 'FFFFFF']);
        } else {
            $f->ecrire("B$debut:C$fin", $bloc['title'], ['gras' => true, 'couleur' => 'C00000']);
        }
        $f->ecrire("I$debut:I$fin", fraction($bloc['ponderation']), ['format' => PCT, 'gras' => true]);
        $f->ecrire("K$debut:K$fin", $bloc['montant'], ['format' => NUM]);
    }
    $bandeau(3, $l, 'RACC');
    $somme($l++, $groupes['racc']);
    $debut = $l;
    $l = $motifs($l, $groupes['racc_motifs']);
    $bandeau($debut, $l, 'Taux racc graph // Motif Ko Crinstall // % du taux de chaque motif KO sans compter les vides');
    $debut = $l;
    $l = $motifs($simples($l, $groupes['sav'], false), $groupes['sav_motifs']);
    $bandeau($debut, $l, 'Comparaison mainteneur fichier');
    $debut = $l;
    $l = $simples($l, $groupes['penalites'], true);
    $bandeau($debut, $l, 'Pénalités');

    $total = ['fond' => BLEU_TOTAL, 'gras' => true, 'couleur' => 'FFFFFF'];
    $f->ecrire("A$l:H$l", 'TOTAL Général', $total);
    $f->ecrire("I$l", fraction($d['total']['ponderation']), $total + ['format' => '0%']);
    $f->ecrire("J$l", null, $total);
    $f->ecrire("K$l", $d['total']['montant'], $total + ['format' => NUM]);
    $f->ecrire("L$l", $d['total']['prime'], $total + ['format' => NUM]);
    $f->volets = 'E3';
    $f->paysage = true;

    // Feuilles de détail (données des graphiques).
    foreach (['Motifs KO RACC' => 'racc_motifs', 'Motifs SAV' => 'sav_motifs'] as $nom => $cle) {
        $bloc = $groupes[$cle]['blocks'][0];
        $codes = $cle === 'sav_motifs';
        $f = $classeur->feuille($nom);
        entetes($f, 1, 1, array_merge(['Motif', 'Nombre', 'Taux (%)'], $codes ? ['Codes', 'Responsabilité'] : []), JAUNE);
        $l = 2;
        foreach ($bloc['graphique'] ?? [] as $m) {
            $f->ecrire("A$l", $m['motif'], ['gauche' => true]);
            $f->ecrire("B$l", $m['nombre']);
            $f->ecrire("C$l", $m['taux'] / 100, ['format' => PCT]);
            if ($codes) {
                $f->ecrire("D$l", implode(', ', $m['codes']));
                $f->ecrire("E$l", $m['responsabilite']);
            }
            $l++;
        }
        $s = ['fond' => VERT_SOMME, 'gras' => true];
        $f->ecrire("A$l", 'Total des motifs renseignés', $s + ['gauche' => true]);
        $f->ecrire("B$l", $bloc['total_motifs'], $s);
        $f->ecrire("C$l", $bloc['total_motifs'] ? 1 : null, $s + ['format' => PCT]);
        $f->largeurs = ['A' => 70, 'B' => 16, 'C' => 16, 'D' => 16, 'E' => 16];
        $f->volets = 'A2';
    }
    return $classeur->contenu();
}

// --------------------------------------------------------------------------
// Responsable de zone
// --------------------------------------------------------------------------
function export_zone(array $d): string
{
    $classeur = new ClasseurXlsx();
    $f = $classeur->feuille('Responsable de zone');
    $f->largeurs = ['A' => 12, 'B' => 14, 'C' => 16, 'D' => 44, 'E' => 12, 'F' => 11, 'G' => 11, 'H' => 12, 'I' => 13,
        'J' => 11, 'K' => 13];
    $titre = ['fond' => VERT_TITRE, 'gras' => true];
    $f->ecrire('A1:D1', 'Secteurs : ' . secteurs($d['meta']['departements'] ?? null, ' / ') . ' — Mois : '
        . ($d['meta']['period'] ?? '—'), ['gras' => true, 'gauche' => true, 'taille' => 11]);
    $f->ecrire('E1:J1', 'Prime (Secteur)', $titre);
    $f->ecrire('K1', 'Plafond Prime', $titre);
    $f->ecrire('A2:D2', 'Indicateurs', $titre);
    entetes($f, 5, 2, ['Résultat', 'KPI Point MIN', 'KPI Point MAX', 'Pondération', 'Bonus Atteint (%)', 'Montant'], VERT_TITRE);
    $f->ecrire('K2', $d['plafond'], ['gras' => true, 'couleur' => 'ED7D31', 'format' => '0']);
    $f->hauteurs[2] = 32;
    $l = 3;
    foreach ($d['sections'] as $s) {
        $debut = $l;
        $sous = array_count_values(array_filter(array_column($s['rows'], 'sous_libelle')));
        foreach ($s['rows'] as $r) {
            if ($r['sous_libelle'] === null) {
                $f->ecrire("B$l:D$l", $r['label'], ['gauche' => true]);
            } else {
                if (isset($sous[$r['sous_libelle']])) {
                    $f->ecrire("B$l:C" . ($l + $sous[$r['sous_libelle']] - 1), $r['sous_libelle']);
                    unset($sous[$r['sous_libelle']]);
                }
                $f->ecrire("D$l", $r['label'], ['gauche' => true]);
            }
            ecrire_kpi($f, $l, 5, $r);
            $f->ecrire("H$l", fraction($r['ponderation']), ['format' => PCT, 'couleur' => BLEU_BONUS]);
            $f->ecrire("J$l", $r['montant'], ['format' => NUM]);
            $l++;
        }
        $somme = ['fond' => VERT_SOMME, 'gras' => true];
        $f->ecrire("B$l:G$l", $s['somme_label'], $somme + ['gauche' => true]);
        $f->ecrire("H$l", fraction($s['ponderation']), $somme + ['format' => PCT]);
        $f->ecrire("I$l", null, $somme);
        $f->ecrire("J$l", $s['montant'], $somme + ['format' => NUM]);
        $f->ecrire("A$debut:A$l", $s['title'], ['gras' => true]);
        $l++;
    }
    $total = ['fond' => BLEU_TOTAL, 'gras' => true, 'couleur' => 'FFFFFF'];
    $f->ecrire("A$l:G$l", 'TOTAL', $total + ['gauche' => true]);
    $f->ecrire("H$l", fraction($d['total']['ponderation']), $total + ['format' => PCT]);
    $f->ecrire("I$l", null, $total);
    $f->ecrire("J$l", $d['total']['montant'], $total + ['format' => NUM]);
    $f->ecrire("K$l", $d['total']['prime'], $total + ['format' => NUM]);
    $f->volets = 'E3';
    $f->paysage = true;

    $f = $classeur->feuille('Contrôle des calculs');
    entetes($f, 1, 1, ['Bloc', 'Indicateur', 'Résultat', 'Numérateur', 'Dénominateur', 'Source / règle',
        'Repris du Conducteur', 'Erreur'], VERT_TITRE);
    $l = 2;
    foreach ($d['sections'] as $s) {
        foreach ($s['rows'] as $r) {
            [$v, $format] = valeur_excel($r['resultat'], $r['unite']);
            foreach ([$s['title'], $r['label'], $v, $r['numerateur'], $r['denominateur'], $r['source'],
                $r['reutilise_conducteur'] ? 'Oui' : 'Non', $r['erreur']] as $i => $x) {
                $f->ecrire(lettre_colonne($i + 1) . $l, $x, ['gauche' => in_array($i, [1, 5, 7], true)]
                    + ($i === 2 ? ['format' => $format] : []));
            }
            $l++;
        }
    }
    $f->largeurs = ['A' => 12, 'B' => 34, 'C' => 12, 'D' => 13, 'E' => 13, 'F' => 60, 'G' => 12, 'H' => 50];
    return $classeur->contenu();
}
