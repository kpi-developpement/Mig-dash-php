<?php
/** Indicateurs de la Prime Conducteur : une fonction par fichier source. */
declare(strict_types=1);

const DEPT_RACC = ['Code Departement', 'Departement', 'Département'];
const DEPT_SAV = ['Departement', 'Département', 'Code Departement'];
const DEPT_AUDIT = ['Departement', 'Département', 'Code Departement', 'CODE_DEPARTEMENT', 'DEPARTEMENT'];

/** clé du résultat => type dans le fichier Pénalités (sans espaces ni accents) */
const TYPES_PENALITES = ['malfacons' => 'malfaconsoi', 'audits' => 'auditstech',
    'check_voisinage' => 'checkvoisinage', 'taux_coupure' => 'tauxcoupures'];

function taux(int $nombre, int $ok): array
{
    return ['nombre' => $nombre, 'nombre_ok' => $ok, 'taux' => pourcentage($ok, $nombre)];
}

/** Volume RACC : Rang 1 par barème et groupe, Rang 4 et +. */
function analyser_rangs(Jeu $j, ?array $depts): array
{
    exiger_colonnes($j, 'perf_rang', 'Zone_statut prise', 'RANG_RDV (copie)', 'GRP_STATUT_CRINSTALL_MNT');
    $j = filtrer_departements($j, $depts, ...DEPT_RACC);
    $n = [];
    $ok = [];
    $rang1 = $rang4 = 0;
    foreach ($j->lignes as $l) {
        $rang = $l['RANG_RDV (copie)'] ?? null;
        if (is_int($rang) || is_float($rang)) {
            $rang4 += $rang >= 4 ? 1 : 0;
        }
        if (!vaut($rang, 1)) {
            continue;
        }
        $rang1++;
        // « HOTLINE\nZONE A » : barème sur la 1re ligne, groupe sur la 2e.
        $p = explode("\n", texte($l['Zone_statut prise'] ?? null));
        if (count($p) === 2) {
            $cle = strtoupper(trim($p[0])) . '|' . str_replace('ZONE ', '', strtoupper(trim($p[1])));
            $n[$cle] = ($n[$cle] ?? 0) + 1;
            $ok[$cle] = ($ok[$cle] ?? 0) + (($l['GRP_STATUT_CRINSTALL_MNT'] ?? null) === 'CR_MNT_OK' ? 1 : 0);
        }
    }
    $perf = [];
    foreach (['PLP', 'Hotline', 'Construction'] as $bareme) {
        foreach (['A', 'B', 'C'] as $groupe) {
            $cle = strtoupper($bareme) . "|$groupe";
            $nb = $n[$cle] ?? 0;
            $perf[$bareme][$groupe] = ['nombre' => $nb, 'repartition' => pourcentage($nb, $rang1),
                'resultat' => pourcentage($ok[$cle] ?? 0, $nb)];
        }
    }
    $total = count($j->lignes);
    return ['performance_rdv_rang1' => $perf,
        'rang1' => ['nombre' => $rang1, 'taux' => pourcentage($rang1, $total)],
        'rang4_plus' => ['nombre' => $rang4, 'taux' => pourcentage($rang4, $total)], 'total_dossiers' => $total];
}

/** Taux RACC Graphe : Migration. */
function analyser_migration(Jeu $j, ?array $depts): array
{
    if (!$j->a('Type Commande') || !$j->a('GRP_STATUT_CRINSTALL_MNT')) {
        throw new ErreurMetier("Colonnes 'Type Commande' ou 'GRP_STATUT_CRINSTALL_MNT' manquantes. " . colonnes_presentes($j));
    }
    $n = $ok = 0;
    foreach (filtrer_departements($j, $depts, ...DEPT_RACC)->lignes as $l) {
        if (($l['Type Commande'] ?? null) === 'MIGRATION') {
            $n++;
            $ok += ($l['GRP_STATUT_CRINSTALL_MNT'] ?? null) === 'CR_MNT_OK' ? 1 : 0;
        }
    }
    return ['migration' => taux($n, $ok)];
}

/** Performance P1 / P2 selon le score client. */
function analyser_p1_p2(Jeu $j, ?array $depts): array
{
    $score = $j->chercher(function ($c) {
        return strpos($c, 'Score client') !== false;
    });
    if ($score === null) {
        throw new ErreurMetier("Colonne 'Score client' introuvable. " . colonnes_presentes($j));
    }
    if (!$j->a('Statut')) {
        throw new ErreurMetier("Colonne 'Statut' introuvable. " . colonnes_presentes($j));
    }
    $cp = $depts ? $j->chercher(function ($c) {
        return strtolower($c) === 'code postal';
    }) : null;
    $r = ['P1' => [0, 0], 'P2' => [0, 0]];
    foreach ($j->lignes as $l) {
        $s = $l[$score] ?? null;
        if (($s !== 'P1' && $s !== 'P2') || ($cp !== null && !in_array(dept_depuis_cp($l[$cp] ?? null), $depts, true))) {
            continue;
        }
        $r[$s][0]++;
        $r[$s][1] += ($l['Statut'] ?? null) === 'Terminé OK' ? 1 : 0;
    }
    return ['p1' => taux(...$r['P1']), 'p2' => taux(...$r['P2'])];
}

/** Transformation GEM : on additionne les volumes, jamais les taux départementaux. */
function analyser_gem(Jeu $j, ?array $depts): array
{
    if (!$j->a('TERMINEE_OK') || !$j->a('TERMINEE_NOK')) {
        throw new ErreurMetier("Colonnes 'TERMINEE_OK' ou 'TERMINEE_NOK' manquantes. " . colonnes_presentes($j));
    }
    $ok = $nok = 0.0;
    foreach (sans_totaux(filtrer_departements($j, $depts, 'Département', 'Departement', 'Code Departement'))->lignes as $l) {
        $a = nombre_fr($l['TERMINEE_OK'] ?? null);
        $b = nombre_fr($l['TERMINEE_NOK'] ?? null);
        if ($a === null || $b === null) {
            throw new ErreurMetier('Volumes GEM invalides : TERMINEE_OK et TERMINEE_NOK doivent être numériques.');
        }
        if ($a < 0 || $b < 0) {
            throw new ErreurMetier('Volumes GEM invalides : les quantités ne peuvent pas être négatives.');
        }
        $ok += $a;
        $nok += $b;
    }
    return ['taux_transformation_gem' => ['nombre_ok' => (int) $ok, 'nombre_nok' => (int) $nok,
        'taux' => pourcentage($ok, $ok + $nok)]];
}

function analyser_satcli(Jeu $j, ?array $depts, string $cle, string $colonne): array
{
    if (!$j->a($colonne) || !$j->a('Nb Notations')) {
        throw new ErreurMetier("Colonnes '$colonne' ou 'Nb Notations' manquantes. " . colonnes_presentes($j));
    }
    $j = filtrer_departements($j, $depts, ...DEPT_RACC);
    $num = (float) array_sum(nombres($j, $colonne));
    $den = (float) array_sum(nombres($j, 'Nb Notations'));
    return [$cle => ['nb_notation' => (int) $num, 'total' => (int) $den, 'taux' => pourcentage($num, $den)]];
}

function analyser_satcli_ok(Jeu $j, ?array $depts): array
{
    return analyser_satcli($j, $depts, 'satcli_ok', 'nb notation 5');
}

function analyser_satcli_nok(Jeu $j, ?array $depts): array
{
    return analyser_satcli($j, $depts, 'satcli_nok', 'nb notation 4-5');
}

/** Comparaison Mainteneurs : Q25.2, Q25.3, Q25.4 et délai de réception (P95). */
function analyser_sav(Jeu $j, ?array $depts): array
{
    $j = filtrer_departements($j, $depts, ...DEPT_SAV);
    $colonne = function (string $motif) use ($j) {
        return $j->chercher(function ($c) use ($motif) {
            return strpos(normaliser($c), $motif) !== false;
        });
    };
    $compter = function (?string $c, array $valeurs, bool $vides) use ($j) {
        if ($c === null) {
            return null;
        }
        $v = nombres($j, $c);
        $n = count(array_filter($v, function ($x) use ($valeurs) {
            return in_array($x, $valeurs, true);
        }));
        $total = $vides ? count($j->lignes) : count($v);
        return ['nombre' => $n, 'total' => $total, 'taux' => pourcentage($n, $total)];
    };
    $r = [
        'q25_2' => $compter($colonne('q25.2'), [1.0], true),          // vides comptées au total
        'q25_4' => $compter($colonne('q25.4'), [1.0, 100.0], false),  // 1 ou « 100,00% »
        'q25_3' => $compter($colonne('q25.3'), [1.0], false),
        'delai_reception' => null,
    ];
    $c = $colonne('delai reception cr px ouvr');
    $v = $c === null ? [] : nombres($j, $c);
    if ($v) {
        $r['delai_reception'] = ['nombre_valeurs' => count($v), 'p95_jours' => arrondi(quantile($v, 0.95))];
    }
    return $r;
}

/** Groupe d'une catégorie du fichier Audit : « ree », « audit » ou null (ignorée). @param mixed $v */
function groupe_categorie($v): ?string
{
    $k = $v === null ? '' : cle_colonne(texte($v));
    if (strpos($k, 'remiseenetat') !== false || strpos($k, 'remisenetat') !== false) {
        return 'ree';
    }
    return preg_match('/audit|pmzmd|amii/', $k) ? 'audit' : null;
}

function colonne_categorie(Jeu $j): ?string
{
    return $j->chercher(function ($c) {
        return in_array(cle_colonne($c), ['categorie', 'category'], true);
    });
}

function p90(array $valeurs, array $extra = []): ?array
{
    if (!$valeurs) {
        return null;
    }
    $p = (float) quantile($valeurs, 0.90); // = CENTILE(…;0,9) d'Excel
    return ['nombre_valeurs' => count($valeurs), 'p90_jours' => arrondi($p), 'p90_jours_brut' => $p] + $extra;
}

/** P90 des seules lignes d'un groupe de catégories. */
function p90_categorie(Jeu $j, string $groupe, ?array $depts): ?array
{
    $cat = colonne_categorie($j);
    $val = null;
    foreach (['percentiledelaitraitementmainteneur', 'delaijourdecimal'] as $voulue) {
        $val = $val ?? $j->chercher(function ($c) use ($voulue) {
            return cle_colonne($c) === $voulue;
        });
    }
    if ($val === null) {
        throw new ErreurMetier('Colonne « Percentile délai traitement mainteneur » introuvable. ' . colonnes_presentes($j));
    }
    $sous = filtrer_departements($j, $depts, ...DEPT_AUDIT)->filtrer(function ($l) use ($cat, $groupe) {
        return groupe_categorie($l[$cat] ?? null) === $groupe;
    });
    $categories = array_values(array_unique(array_map('texte', $sous->valeurs($cat))));
    sort($categories, SORT_STRING);
    return p90(nombres($sous, $val), ['colonne' => trim($val), 'categories' => $categories,
        'methode' => 'P90 par ensemble de catégories (V4.22)']);
}

function analyser_audit(Jeu $j, ?array $depts): array
{
    if (colonne_categorie($j) !== null) {
        return ['delai_audit_pm' => p90_categorie($j, 'audit', $depts)];
    }
    $c = $j->chercher(function ($c) {
        $c = mb_strtolower($c);
        return strpos($c, 'audit') !== false && strpos($c, 'jour') !== false;
    });
    if ($c === null) {
        throw new ErreurMetier("Colonne 'délai jour décimal Audit' introuvable. " . colonnes_presentes($j));
    }
    return ['delai_audit_pm' => p90(nombres(filtrer_departements($j, $depts, ...DEPT_SAV), $c))];
}

/** Remise en état : colonne « délai jour décimal », jamais celle de l'Audit. */
function analyser_ree(Jeu $j, ?array $depts): array
{
    if (colonne_categorie($j) !== null) {
        return ['delai_ree' => p90_categorie($j, 'ree', $depts)];
    }
    $c = $j->chercher(function ($c) {
        return cle_colonne($c) === 'delaijourdecimal';
    });
    if ($c === null) {
        throw new ErreurMetier("Colonne 'délai jour décimal' introuvable pour le REE. " . colonnes_presentes($j));
    }
    return ['delai_ree' => p90(nombres(filtrer_departements($j, $depts, ...DEPT_AUDIT), $c), ['colonne' => $c])];
}

/** Pénalités : total de la colonne MONTANT par type. */
function analyser_penalites(Jeu $j, ?array $depts): array
{
    $cols = [];
    foreach ($j->colonnes as $c) {
        $cols[cle_colonne($c)] = $c;
    }
    if (!isset($cols['penalite'], $cols['montant'])) {
        throw new ErreurMetier('Colonnes PENALITE / MONTANT introuvables. ' . colonnes_presentes($j));
    }
    $somme = array_fill_keys(TYPES_PENALITES, 0.0);
    $nb = array_fill_keys(TYPES_PENALITES, 0);
    foreach (filtrer_departements($j, $depts, 'DEPARTEMENT', 'Departement', 'Département', 'Code Departement')->lignes as $l) {
        $type = cle_colonne(texte($l[$cols['penalite']] ?? null));
        if (isset($nb[$type])) {
            $nb[$type]++;
            $somme[$type] += nombre_fr($l[$cols['montant']] ?? null) ?? 0;
        }
    }
    $r = [];
    foreach (TYPES_PENALITES as $cle => $type) {
        $r[$cle] = ['montant' => arrondi($somme[$type]), 'nombre' => $nb[$type]];
    }
    return $r;
}

/** Fraude PTO : valeurs à 1 / valeurs renseignées. */
function analyser_fraude(Jeu $j, ?array $depts): array
{
    $j = filtrer_departements($j, $depts, 'CODE_DEPARTEMENT', 'Code Departement', 'Departement', 'Département');
    $c = $j->chercher(function ($c) {
        return cle_colonne($c) === 'tauxdesptoincoherentes';
    });
    if ($c === null) {
        throw new ErreurMetier('Colonne « Taux des PTO incohérentes » introuvable. ' . colonnes_presentes($j));
    }
    $un = $total = $inattendues = 0;
    foreach ($j->valeurs($c) as $v) {
        if ($v === null || rogner(texte($v)) === '') {
            continue;
        }
        $n = nombre_fr($v);
        $total++;
        $un += $n === 1.0 ? 1 : 0;
        $inattendues += $n !== 1.0 && $n != 0 || $n === null ? 1 : 0;
    }
    return ['nombre' => $un, 'total' => $total, 'taux' => pourcentage($un, $total), 'valeurs_inattendues' => $inattendues];
}

/** Absences des départements choisis / total du mois tous départements. */
function analyser_absence(Jeu $j, ?array $depts): array
{
    $cols = [];
    foreach ($j->colonnes as $c) {
        $cols[cle_colonne($c)] = $c;
    }
    if (!isset($cols['departement'], $cols['nombre'])) {
        throw new ErreurMetier('Colonnes « Departement » / « Nombre » introuvables. ' . colonnes_presentes($j));
    }
    $effectif = $absences = 0.0;
    $parDept = [];
    foreach ($j->lignes as $l) {
        $d = entier($l[$cols['departement']] ?? null);
        if ($d === null) {
            continue; // ligne de total
        }
        $n = nombre_fr($l[$cols['nombre']] ?? null);
        if ($n === null) {
            throw new ErreurMetier('Absence technicien : la colonne « Nombre » doit être numérique.');
        }
        $effectif += $n;
        if (!$depts || in_array($d, $depts, true)) {
            $absences += $n;
            $parDept[$d] = ($parDept[$d] ?? 0.0) + $n;
        }
    }
    ksort($parDept);
    $court = function (float $v) {
        return floor($v) === $v ? (int) $v : arrondi($v);
    };
    $detail = [];
    foreach ($parDept as $d => $n) {
        $detail[] = ['departement' => $d, 'absences' => $court($n)];
    }
    return ['absences' => $court($absences), 'effectif' => $court($effectif),
        'affichage' => texte($court($absences)) . ' / ' . texte($court($effectif)),
        'taux' => pourcentage($absences, $effectif), 'par_departement' => $detail];
}

// --------------------------------------------------------------------------
// Samedis travaillés : calculés uniquement sur les samedis choisis à l'écran
// --------------------------------------------------------------------------
/** @return string[] samedis du mois, « AAAA-MM-JJ » */
function samedis_du_mois(?string $mois): array
{
    $r = [];
    for ($j = 1; $mois !== null && checkdate((int) substr($mois, 5), $j, (int) substr($mois, 0, 4)); $j++) {
        if (est_samedi("$mois-" . deux($j))) {
            $r[] = "$mois-" . deux($j);
        }
    }
    return $r;
}

/** Jour d'une cellule date : ISO, « jj/mm/aaaa » ou numéro de série Excel. @param mixed $v */
function jour_de($v): ?string
{
    $s = $v === null ? '' : texte($v);
    if (preg_match('/^\s*(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
        [$a, $mo, $j] = [$m[1], $m[2], $m[3]];
    } elseif (preg_match('~^\s*(\d{1,2})/(\d{1,2})/(\d{4})~', $s, $m)) {
        [$a, $mo, $j] = [$m[3], $m[2], $m[1]];
    } elseif (preg_match('/^\s*\d{5}(\.\d+)?\s*$/', $s)) {
        return (float) $s >= 30000 && (float) $s <= 80000 ? substr(date_excel((float) $s), 0, 10) : null;
    } else {
        return null;
    }
    return checkdate((int) $mo, (int) $j, (int) $a) ? "$a-" . deux((int) $mo) . '-' . deux((int) $j) : null;
}

/** @param string[] $choisis */
function compter_samedis(Jeu $j, string $colonneDate, string $label, array $samedis, array $choisis, callable $ok): array
{
    $n = $oks = array_fill_keys($samedis, 0);
    $dates = 0;
    foreach ($j->lignes as $l) {
        $jour = jour_de($l[$colonneDate] ?? null);
        $dates += $jour !== null ? 1 : 0;
        if ($jour !== null && isset($n[$jour])) {
            $n[$jour]++;
            $oks[$jour] += $ok($l) ? 1 : 0;
        }
    }
    if ($j->lignes && !$dates) {
        throw new ErreurMetier("$label : la colonne « $colonneDate » ne contient pas de dates exploitables.");
    }
    $parJour = [];
    $total = $totalOk = 0;
    foreach ($samedis as $s) {
        $parJour[] = ['date' => $s] + taux($n[$s], $oks[$s]);
        if (in_array($s, $choisis, true)) {
            $total += $n[$s];
            $totalOk += $oks[$s];
        }
    }
    return ['samedis' => $choisis, 'nombre' => $total, 'nombre_ok' => $totalOk,
        'taux' => $choisis ? pourcentage($totalOk, $total) : null, 'colonne_date' => $colonneDate, 'par_samedi' => $parJour];
}

function colonne_par_nom(Jeu $j, string ...$noms): ?string
{
    $cols = [];
    foreach ($j->colonnes as $c) {
        $cols[normaliser($c)] = $c;
    }
    foreach ($noms as $n) {
        if (isset($cols[normaliser($n)])) {
            return $cols[normaliser($n)];
        }
    }
    return null;
}

/** RACC hors brassage des samedis choisis. */
function analyser_samedi_racc(Jeu $j, array $samedis, array $choisis, ?array $depts): array
{
    if (!$j->a('GRP_STATUT_CRINSTALL_MNT')) {
        throw new ErreurMetier("Colonne 'GRP_STATUT_CRINSTALL_MNT' manquante. " . colonnes_presentes($j));
    }
    $types = array_values(array_filter($j->colonnes, function ($c) {
        $c = strtolower($c);
        return strpos($c, 'type') !== false && (strpos($c, 'commande') !== false || strpos($c, 'cmd') !== false);
    }));
    $j = filtrer_departements($j, $depts, ...DEPT_RACC)->filtrer(function ($l) use ($types) {
        foreach ($types as $c) {
            if (isset($l[$c]) && stripos(texte($l[$c]), 'BRASSAGE') !== false) {
                return false;
            }
        }
        return true;
    });
    $label = 'Performance RACC samedi';
    $col = colonne_par_nom($j, 'Date Rdv Racc', 'Dat Heur Rdv', 'Date Heure Rdv', 'Date Rdv') ?? $j->chercher(function ($c) {
        $c = mb_strtolower(trim($c));
        return (strpos($c, 'date') !== false || strpos($c, 'dat ') === 0) && strpos($c, 'rdv') !== false
            && !preg_match('/cohorte|anneemois|semaine|mois|cloture|clôture/u', $c);
    });
    if ($col === null) {
        throw new ErreurMetier("$label : colonne de date de RDV introuvable pour identifier les samedis. " . colonnes_presentes($j));
    }
    return compter_samedis($j, $col, $label, $samedis, $choisis, function ($l) {
        return ($l['GRP_STATUT_CRINSTALL_MNT'] ?? null) === 'CR_MNT_OK';
    }) + ['colonnes_type_commande' => $types];
}

/** SAV (Q25.2 = 1) des samedis choisis, par « Date Debut Rdv Client ». */
function analyser_samedi_sav(Jeu $j, array $samedis, array $choisis, ?array $depts): array
{
    $j = filtrer_departements($j, $depts, ...DEPT_SAV);
    $q = $j->chercher(function ($c) {
        return strpos(strtolower($c), 'q25.2') !== false;
    });
    if ($q === null) {
        throw new ErreurMetier("Colonne 'Q25.2' introuvable. " . colonnes_presentes($j));
    }
    $label = 'Performance SAV samedi';
    $col = colonne_par_nom($j, 'Date Debut Rdv Client');
    if ($col === null) {
        throw new ErreurMetier("$label : colonne « Date Debut Rdv Client » introuvable pour identifier les samedis. "
            . colonnes_presentes($j));
    }
    return compter_samedis($j, $col, $label, $samedis, $choisis, function ($l) use ($q) {
        return nombre_fr($l[$q] ?? null) === 1.0;
    });
}
