<?php
/** Rapports Migration, P1, BTE / BTW et WSF : une seule lecture de la table, puis agrégation. */
declare(strict_types=1);

const CHARGES = ['Hicham HYANI', 'Kamel BOUCHAKOR', 'Quentin TRICHEUX', 'Romain CARNEIRO'];

/** Date d'un filtre (« AAAA-MM-JJ », heure facultative). */
function date_filtre(string $nom): ?string
{
    $v = url_texte($nom);
    if ($v === null || $v === '') {
        return null;
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})([T ](\d{2}:\d{2}(:\d{2})?))?$/D', $v, $m)
        || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        throw new ErreurHttp(400, "Date invalide : $v");
    }
    return "$m[1]-$m[2]-$m[3] " . ($m[5] ?? '00:00:00');
}

/** Lignes d'un rapport, filtrées par dates d'import, dates métier et périmètre. */
function lignes_rapport(string $table, string $colonnes, string $colDate, string $colDept, ?array $perimetre): PDOStatement
{
    $where = ['1 = 1'];
    $params = [];
    foreach (['date_import' => 'last_updated_at', 'date_metier' => $colDate] as $filtre => $col) {
        if (($d = date_filtre("{$filtre}_from")) !== null) {
            $where[] = "$col >= ?";
            $params[] = $d;
        }
        if (($d = date_filtre("{$filtre}_to")) !== null) {
            $where[] = "$col <= ? + INTERVAL 86399 SECOND"; // journée de fin comprise
            $params[] = $d;
        }
    }
    if ($perimetre !== null) {
        $where[] = "$colDept IN (" . marqueurs(count($perimetre)) . ')';
        $params = array_merge($params, $perimetre);
    }
    return requete("SELECT $colonnes FROM $table WHERE " . implode(' AND ', $where) . ' ORDER BY id', $params);
}

/** Regroupe par chargé puis département : clés triées, « non renseigné » en premier pour les chargés, en dernier pour les départements. */
function ranger_par_charge(array $agents, callable $stats): array
{
    ksort($agents, SORT_STRING);
    $r = [];
    foreach ($agents as $agent) {
        $depts = $agent['depts'];
        uksort($depts, function ($a, $b) {
            return ($a === '') <=> ($b === '') ?: (int) $a <=> (int) $b;
        });
        $rows = [];
        foreach ($depts as $d => $c) {
            $rows[] = ['departement' => $d === '' ? null : (int) $d] + $stats($c);
        }
        $r[] = ['chargé' => $agent['nom'], 'departements' => $rows, 'total' => $stats($agent['total'])];
    }
    return $r;
}

// --------------------------------------------------------------------------
// Migration
// --------------------------------------------------------------------------
function rapport_mig(?array $perimetre): array
{
    $lignes = [];
    $source = 0;
    $derniere = '';
    foreach (lignes_rapport('mig_cr', 'charge, code_departement d, statut_cr s, sttt_tecnow t, type_commande_mkt k,
            date_rdv_racc dt', 'date_rdv_racc', 'code_departement', $perimetre) as $l) {
        $source++;
        if ($l['k'] === 'MIGRATION') {
            $lignes[] = $l;
            $derniere = max($derniere, (string) $l['dt']);
        }
    }
    [$semaine, $annee] = $derniere === '' ? [null, null] : semaine_iso($derniere);
    // Compteurs [total, OK, en attente] : tout, hors annulation, semaine en cours (hors annulation).
    $zero = ['g' => [0, 0, 0], 'h' => [0, 0, 0], 's' => [0, 0, 0]];
    $agents = [];
    $general = $zero;
    foreach ($lignes as $l) {
        $blocs = ['g'];
        if ($l['t'] !== 'ANNULEE') {
            $blocs[] = 'h';
            if ($l['dt'] !== null && semaine_iso($l['dt'])[0] === $semaine) {
                $blocs[] = 's';
            }
        }
        $a = 'a' . $l['charge'];
        $d = (string) $l['d'];
        $agents[$a] = $agents[$a] ?? ['nom' => $l['charge'], 'depts' => [], 'total' => $zero];
        $agents[$a]['depts'][$d] = $agents[$a]['depts'][$d] ?? $zero;
        foreach ([&$agents[$a]['total'], &$agents[$a]['depts'][$d], &$general] as &$c) {
            foreach ($blocs as $b) {
                $c[$b][0]++;
                $c[$b][1] += $l['s'] === 'CR_MNT_OK' ? 1 : 0;
                $c[$b][2] += $l['s'] === 'CR_EN_ATTENTE' ? 1 : 0;
            }
        }
        unset($c);
    }
    $stats = function (array $c): array {
        return ['global_m07' => bloc_perf($c['g']), 'global_hors_annulation' => array_slice(bloc_perf($c['h']), 1),
            'semaine_en_cours' => bloc_perf($c['s'])];
    };
    return ['meta' => ['nb_lignes_source' => $source, 'nb_lignes_migration' => count($lignes), 'sheet_name' => null,
        'semaine_courante' => $semaine, 'annee_courante' => $annee],
        'agents' => ranger_par_charge($agents, $stats), 'total_general' => $stats($general)];
}

/** Perf brute = OK / total ; projetée = (OK + en attente / 2) / total. */
function bloc_perf(array $c): array
{
    [$n, $ok, $attente] = $c;
    return ['nombre_cr' => $n, 'perf_brute' => pourcentage($ok, $n), 'perf_projetee' => pourcentage($ok + $attente / 2, $n)];
}

// --------------------------------------------------------------------------
// P1
// --------------------------------------------------------------------------
function rapport_p1(?array $perimetre, ?int $semaineChoisie): array
{
    $lignes = [];
    $semaines = [];
    foreach (lignes_rapport('p1_cr', 'charge, code_postal, statut, debut_fenetre_arrivee dt',
        'debut_fenetre_arrivee', 'departement', $perimetre) as $l) {
        $l['sem'] = $l['dt'] === null ? null : semaine_iso($l['dt'])[0];
        $l['ok'] = $l['statut'] === 'Terminé OK' ? 1 : 0;
        $l['ko'] = in_array($l['statut'], ['Terminé KO', 'Terminé NOK'], true) ? 1 : 0;
        $lignes[] = $l;
        if ($l['sem'] !== null) {
            $s = $semaines[$l['sem']] ?? [0, 0, $l['dt']];
            $semaines[$l['sem']] = [$s[0] + 1, $s[1] + $l['ok'] + $l['ko'], min($s[2], $l['dt'])];
        }
    }
    ksort($semaines);
    // Semaine en cours : la plus récente terminée à 20 % au moins (évite une semaine 100 % future).
    $semaine = $lignes ? $semaineChoisie : null;
    if ($semaine === null) {
        foreach (array_reverse($semaines, true) as $sem => $s) {
            if ($s[1] / $s[0] >= 0.20) {
                $semaine = $sem;
                break;
            }
        }
        $semaine = $semaine ?? ($semaines ? max(array_keys($semaines)) : null);
    }
    $zero = ['g' => [0, 0, 0], 's' => [0, 0, 0]];
    $agents = [];
    $general = $zero;
    foreach ($lignes as $l) {
        $a = 'a' . $l['charge'];
        $d = (string) dept_depuis_cp($l['code_postal']);
        $agents[$a] = $agents[$a] ?? ['nom' => $l['charge'], 'depts' => [], 'total' => $zero];
        $agents[$a]['depts'][$d] = $agents[$a]['depts'][$d] ?? $zero;
        foreach ([&$agents[$a]['total'], &$agents[$a]['depts'][$d], &$general] as &$c) {
            foreach ($l['sem'] !== null && $l['sem'] === $semaine ? ['g', 's'] : ['g'] as $b) {
                $c[$b][0]++;
                $c[$b][1] += $l['ok'];
                $c[$b][2] += 1 - $l['ok'] - $l['ko'];
            }
        }
        unset($c);
    }
    $stats = function (array $c): array {
        return ['global_m07' => bloc_perf($c['g']), 'semaine_en_cours' => bloc_perf($c['s'])];
    };
    $resume = [];
    foreach ($semaines as $sem => $s) {
        $resume[] = ['semaine' => $sem, 'nombre_cr' => $s[0], 'terminees' => $s[1], 'taux_completion' => pourcentage($s[1], $s[0])];
    }
    return ['meta' => ['nb_lignes_source' => count($lignes), 'nb_lignes_filtrees' => count($lignes), 'sheet_name' => null,
        'date_from' => null, 'date_to' => null, 'semaine_en_cours' => $semaine,
        'annee_courante' => isset($semaines[$semaine]) ? semaine_iso($semaines[$semaine][2])[1] : null,
        'semaines_disponibles' => $resume, 'report_type' => 'p1'],
        'agents' => ranger_par_charge($agents, $stats), 'total_general' => $stats($general)];
}

// --------------------------------------------------------------------------
// BTE / BTW (lignes WSF)
// --------------------------------------------------------------------------
function rapport_bte(?array $perimetre, ?string $semaineChoisie): array
{
    $lignes = lignes_rapport('bte_cr', 'bte_wsf t, code_departement d, statut_rdv_tecnow s, semaine_validation sem',
        'date_validation', 'code_departement', $perimetre)->fetchAll();
    $semaines = [];
    foreach ($lignes as $l) {
        if ($l['sem'] !== null) {
            $s = $semaines[$l['sem']] ?? [0, 0, 0];
            $ok = $l['s'] === 'TERMINEE_OK' ? 1 : 0;
            $semaines[$l['sem']] = [$s[0] + 1, $s[1] + $ok, $s[2] + ($ok || $l['s'] === 'TERMINEE_NOK' ? 1 : 0)];
        }
    }
    ksort($semaines, SORT_STRING);
    $semaine = $lignes ? ($semaineChoisie ?: null) : null;
    if ($semaine === null && $semaines) {
        $desc = array_reverse($semaines, true);
        $semaine = (string) array_keys($desc)[0];
        foreach ($desc as $sem => $s) {
            if ($s[2] / $s[0] >= 0.20) {
                $semaine = (string) $sem;
                break;
            }
        }
    }
    $perf = function (array $c): array {
        return ['nombre_cr' => $c[0], 'perf' => pourcentage($c[1], $c[0])];
    };
    $stats = function (array $c) use ($perf): array {
        return ['global_mois' => $perf($c['g']), 'semaine' => $perf($c['s'])];
    };
    $zero = ['g' => [0, 0], 's' => [0, 0]];
    $tableau = function (string $type) use ($lignes, $semaine, $stats, $zero): array {
        // Le fichier n'a pas de colonne chargé : il vient du référentiel des départements.
        $agents = [];
        foreach (CHARGES as $nom) {
            $agents[$nom] = ['depts' => [], 'total' => $zero];
        }
        foreach (DEPARTEMENTS as $d => $info) {
            $agents[$info[1]]['depts'][$d] = $zero;
        }
        $general = $zero;
        foreach ($lignes as $l) {
            if ($l['t'] !== $type) {
                continue;
            }
            $d = $l['d'] === null ? null : (int) $l['d'];
            $nom = DEPARTEMENTS[$d ?? 0][1] ?? 'Non affecté';
            $agents[$nom] = $agents[$nom] ?? ['depts' => [], 'total' => $zero];
            $cibles = [&$agents[$nom]['total'], &$general];
            if ($d !== null) {
                $agents[$nom]['depts'][$d] = $agents[$nom]['depts'][$d] ?? $zero;
                $cibles[] = &$agents[$nom]['depts'][$d];
            }
            foreach ($cibles as &$c) {
                foreach ($l['sem'] !== null && $l['sem'] === $semaine ? ['g', 's'] : ['g'] as $b) {
                    $c[$b][0]++;
                    $c[$b][1] += $l['s'] === 'TERMINEE_OK' ? 1 : 0;
                }
            }
            unset($c, $cibles);
        }
        $r = [];
        foreach ($agents as $nom => $a) {
            ksort($a['depts']);
            $rows = [];
            foreach ($a['depts'] as $d => $c) {
                $rows[] = ['departement' => $d] + $stats($c);
            }
            $r[] = ['chargé' => $nom, 'departements' => $rows, 'total' => $stats($a['total'])];
        }
        return ['agents' => $lignes ? $r : [], 'total_general' => $stats($general)];
    };
    $resume = [];
    foreach ($semaines as $sem => $s) {
        $num = preg_match('/^.*?-S\s*(\d+)\s*$/', (string) $sem, $m) ? (int) $m[1] : null;
        $resume[] = ['semaine' => (string) $sem, 'semaine_num' => $num, 'nombre_cr' => $s[0], 'nombre_ok' => $s[1],
            'taux' => pourcentage($s[1], $s[0])];
    }
    return ['meta' => ['nb_lignes_source' => count($lignes), 'nb_lignes_filtrees' => count($lignes), 'sheet_name' => null,
        'date_from' => null, 'date_to' => null, 'semaine_en_cours' => $semaine, 'semaines_disponibles' => $resume,
        'report_type' => 'bte', 'objectif_bte' => 75, 'objectif_btw' => 85],
        'bte' => $tableau('BTE'), 'btw' => $tableau('WSF')];
}

// --------------------------------------------------------------------------
// WSF : Wholesales, hors Statut Wo « New »
// --------------------------------------------------------------------------
function rapport_wsf(?array $perimetre, ?int $semaineChoisie): array
{
    $lignes = $semaines = [];
    foreach (lignes_rapport('wsf_cr', 'charge, departement d, type_entreprise te, statut_wo wo, statut_rdv s,
            taux_declenchement_gem g, semaine sem', 'date_debut_plnn', 'departement', $perimetre) as $l) {
        if ($l['te'] !== 'Wholesales' || $l['wo'] === 'New') {
            continue;
        }
        $l['decl'] = $l['g'] !== null && (int) $l['g'] === 1 ? 1 : 0;
        $l['transfo'] = $l['s'] === 'Completed' ? 1 : 0;
        $l['sem'] = $l['sem'] === null ? null : (int) $l['sem'];
        $lignes[] = $l;
        if ($l['sem'] !== null) {
            $s = $semaines[$l['sem']] ?? [0, 0];
            $semaines[$l['sem']] = [$s[0] + 1, $s[1] + $l['decl']];
        }
    }
    ksort($semaines);
    // Semaine en cours : la plus récente avec au moins 20 % des déclenchements de la meilleure semaine.
    $semaine = $lignes ? ($semaineChoisie ?: null) : null;
    if ($semaine === null && $semaines) {
        $max = max(array_column($semaines, 1));
        $semaine = max(array_keys($semaines));
        foreach ($max ? array_reverse($semaines, true) : [] as $sem => $s) {
            if ($s[1] >= $max * 0.20) {
                $semaine = $sem;
                break;
            }
        }
    }
    $perf = function (array $c): array {
        return ['nombre_declenche' => $c[1], 'taux_declenche' => pourcentage($c[1], $c[0]),
            'nombre_transfo' => $c[2], 'taux_transfo' => pourcentage($c[2], $c[0])];
    };
    $stats = function (array $c) use ($perf): array {
        return ['global_mois' => $perf($c['g']), 'semaine' => $perf($c['s'])];
    };
    $zero = ['g' => [0, 0, 0], 's' => [0, 0, 0]];
    $agents = [];
    foreach (CHARGES as $nom) {
        $agents[$nom] = ['depts' => [], 'total' => $zero];
    }
    $general = $zero;
    foreach ($lignes as $l) {
        $cibles = [&$general];
        if (isset($agents[$l['charge']])) {
            $cibles[] = &$agents[$l['charge']]['total'];
            if ($l['d'] !== null) {
                $d = (int) $l['d'];
                $agents[$l['charge']]['depts'][$d] = $agents[$l['charge']]['depts'][$d] ?? $zero;
                $cibles[] = &$agents[$l['charge']]['depts'][$d];
            }
        }
        foreach ($cibles as &$c) {
            foreach ($l['sem'] !== null && $l['sem'] === $semaine ? ['g', 's'] : ['g'] as $b) {
                $c[$b][0]++;
                $c[$b][1] += $l['decl'];
                $c[$b][2] += $l['transfo'];
            }
        }
        unset($c, $cibles);
    }
    $r = [];
    foreach ($lignes ? $agents : [] as $nom => $a) {
        ksort($a['depts']);
        $rows = [];
        foreach ($a['depts'] as $d => $c) {
            $rows[] = ['departement' => $d] + $stats($c);
        }
        $r[] = ['chargé' => $nom, 'departements' => $rows, 'total' => $stats($a['total'])];
    }
    $resume = [];
    foreach ($semaines as $sem => $s) {
        $resume[] = ['semaine' => $sem, 'nombre_cr' => $s[0], 'declenches' => $s[1], 'taux_declenche' => pourcentage($s[1], $s[0])];
    }
    return ['meta' => ['nb_lignes_source' => count($lignes), 'nb_lignes_filtrees' => count($lignes), 'sheet_name' => null,
        'date_from' => null, 'date_to' => null, 'semaine_en_cours' => $semaine, 'semaines_disponibles' => $resume,
        'report_type' => 'wsf'], 'agents' => $r, 'total_general' => $stats($general)];
}
