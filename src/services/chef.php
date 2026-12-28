<?php
/**
 * Prime Chef d'équipe. Rang 1, CR OK, délais et pénalités viennent de la Prime
 * Conducteur ; seuls Rang 2 et +, motifs KO RACC et motifs SAV sont calculés ici.
 *
 * Taux du motif = occurrences / motifs renseignés ; montant = plafond × pondération × bonus.
 */
declare(strict_types=1);

/** Codes de clôture SAV → libellé et responsabilité (donnees/codes_cloture_sav.csv). */
function codes_cloture(): array
{
    static $codes = null;
    if ($codes === null) {
        $codes = [];
        foreach (array_slice(file(RACINE . '/donnees/codes_cloture_sav.csv', FILE_IGNORE_NEW_LINES), 1) as $l) {
            $c = array_map('trim', explode(';', $l));
            if ($c[0] !== '') {
                $codes[strtoupper($c[0])] = ['libelle' => $c[1] ?? '', 'responsabilite' => $c[2] ?? ''];
            }
        }
    }
    return $codes;
}

/** Comparaison des motifs : sans accents, apostrophes ni casse. */
function normaliser_motif(string $s): string
{
    $s = str_replace(["'", '’', '`'], '', mb_strtolower($s));
    return trim(preg_replace('/\s+/', ' ', preg_replace('/\s*-\s*/', ' - ', strtolower(sans_accents($s)))));
}

/** Première colonne dont le nom contient tous les mots. */
function colonne_contenant(Jeu $j, string ...$mots): ?string
{
    return $j->chercher(function ($c) use ($mots) {
        $nom = str_replace(' ', '', normaliser_motif($c));
        foreach ($mots as $m) {
            if (strpos($nom, $m) === false) {
                return false;
            }
        }
        return true;
    });
}

const DEPT_TOUS = ['Code Departement', 'Departement', 'Département', 'DEPARTEMENT', 'Code département', 'CODE_DEPARTEMENT'];

function ligne_chef(string $label, array $v): array
{
    $v += ['nombre' => null, 'repartition' => null, 'resultat' => null, 'kpi_min' => null, 'kpi_max' => null,
        'ponderation' => null, 'bonus' => null, 'montant' => null, 'unite' => 'pct', 'reutilise' => false, 'detail' => null];
    return [
        'label' => $label, 'nombre' => $v['nombre'], 'repartition' => arrondi_ou_null($v['repartition']),
        'resultat' => arrondi_ou_null($v['resultat']), 'kpi_min' => $v['kpi_min'], 'kpi_max' => $v['kpi_max'],
        'ponderation' => $v['ponderation'], 'bonus' => $v['bonus'] === null ? null : arrondi($v['bonus'] * 100),
        'montant' => arrondi_ou_null($v['montant']), 'unite' => $v['unite'],
        'reutilise_conducteur' => $v['reutilise'], 'detail' => $v['detail'],
    ];
}

function bloc_chef(string $cle, string $titre, string $genre, array $rows, float $ponderation, float $montant, array $extra): array
{
    return ['key' => $cle, 'title' => $titre, 'kind' => $genre, 'rows' => $rows,
        'ponderation' => arrondi($ponderation), 'montant' => arrondi($montant)] + $extra;
}

function bloc_rang1(array $sections, array $p, float $plafond): array
{
    $rang1 = $sections['indicateur_racc_par_rang']['performance_rdv_rang1'] ?? [];
    $rows = [];
    $total = 0.0;
    foreach (RANG1_KPI as $bareme => $groupes) {
        foreach (array_keys($groupes) as $g) {
            $k = $p["r1.$bareme.$g"];
            $c = $rang1[$bareme][$g] ?? [];
            $rep = $c['repartition'] ?? 0.0;
            $res = $c['resultat'] ?? null;
            $bonus = (bonus_atteint($res, $k['min'], $k['max']) ?? 0.0) * $rep / 100;
            $total += $bonus;
            $rows[] = ligne_chef("Barème $bareme — Groupe $g", ['nombre' => $c['nombre'] ?? 0, 'repartition' => $rep,
                'resultat' => $res ?? 0.0, 'kpi_min' => $k['min'], 'kpi_max' => $k['max'], 'bonus' => $bonus,
                'reutilise' => true, 'detail' => ['bareme' => $bareme, 'groupe' => $g]]);
        }
    }
    $pond = $p['r1.bloc']['ponderation'];
    return bloc_chef('racc_rang1', "Performances des RDV d'installation de Rang 1 (par date de RDV)", 'groupes', $rows,
        $pond, $plafond * $pond / 100 * $total, ['disponible' => (bool) $rang1, 'reutilise_conducteur' => true]);
}

function bloc_rang2(?Jeu $j, ?array $depts, array $p, float $plafond): array
{
    $erreurs = [];
    $n = $ok = ['A' => 0, 'B' => 0, 'C' => 0];
    if ($j === null || $j->vide()) {
        $erreurs[] = 'Volume RACC absent pour ce mois.';
    } else {
        $j = filtrer_departements($j, $depts, ...DEPT_TOUS);
        $cols = [
            'zone contrat 2023' => colonne_contenant($j, 'zone', 'contrat', '2023') ?? colonne_contenant($j, 'zone', 'contrat'),
            'RANG_RDV' => $j->parmi('RANG_RDV (copie)') ?? colonne_contenant($j, 'rang', 'rdv'),
            'GRP_STATUT_CRINSTALL_MNT' => $j->parmi('GRP_STATUT_CRINSTALL_MNT'),
        ];
        $absentes = array_keys(array_filter($cols, 'is_null'));
        if ($absentes) {
            $erreurs[] = 'Volume RACC : colonne(s) introuvable(s) : ' . implode(', ', $absentes) . '. ' . liste_colonnes($j);
        } else {
            [$zone, $rang, $statut] = array_values($cols);
            foreach ($j->lignes as $l) {
                // « Groupe A », « ZONE A », « A »… → A
                if (decimal($l[$rang] ?? null) >= 2
                    && preg_match('/([ABC])\s*$/', strtoupper(texte($l[$zone] ?? null)), $m)) {
                    $n[$m[1]]++;
                    $ok[$m[1]] += ($l[$statut] ?? null) === 'CR_MNT_OK' ? 1 : 0;
                }
            }
        }
    }
    $somme = array_sum($n);
    $rows = [];
    $total = 0.0;
    foreach ($n as $g => $nb) {
        $k = $p["r2.$g"];
        $rep = pct_exact($nb, $somme) ?? 0.0;
        $res = pct_exact($ok[$g], $nb) ?? 0.0;
        $bonus = ($nb ? bonus_atteint($res, $k['min'], $k['max']) : 0.0) * $rep / 100;
        $total += $bonus;
        $rows[] = ligne_chef("Groupe $g", ['nombre' => $nb, 'repartition' => $rep, 'resultat' => $res,
            'kpi_min' => $k['min'], 'kpi_max' => $k['max'], 'bonus' => $bonus,
            'detail' => ['groupe' => $g, 'nombre_ok' => $ok[$g]]]);
    }
    $pond = $p['r2.bloc']['ponderation'];
    return bloc_chef('racc_rang2', 'Rang 2 et + — % Volume RACC // Zone contrat 2023', 'groupes', $rows, $pond,
        $plafond * $pond / 100 * $total, ['disponible' => !$erreurs, 'errors' => $erreurs, 'total_rdv' => $somme]);
}

function liste_colonnes(Jeu $j, int $max = 30): string
{
    $reste = count($j->colonnes) - $max;
    return 'Colonnes présentes : ' . implode(', ', array_slice($j->colonnes, 0, $max)) . ($reste > 0 ? " (+$reste)" : '');
}

/** Occurrences de chaque valeur renseignée, de la plus à la moins fréquente. @return array{0:array,1:int} */
function repartition(array $valeurs): array
{
    $n = [];
    $total = 0;
    foreach ($valeurs as $v) {
        $v = $v === null ? '' : rogner(texte($v));
        if ($v !== '' && strtolower($v) !== 'nan') {
            $n["=$v"] = ($n["=$v"] ?? 0) + 1;
            $total++;
        }
    }
    $r = [];
    foreach ($n as $v => $nb) {
        $r[] = ['motif' => substr($v, 1), 'nombre' => $nb, 'taux' => pourcentage($nb, $total)];
    }
    return [trier_motifs($r), $total];
}

/** Tri par nombre décroissant, à égalité dans l'ordre du fichier. */
function trier_motifs(array $motifs): array
{
    $ordre = array_keys($motifs);
    usort($ordre, function ($a, $b) use ($motifs) {
        return $motifs[$b]['nombre'] <=> $motifs[$a]['nombre'] ?: $a <=> $b;
    });
    return array_map(function ($i) use ($motifs) {
        return $motifs[$i];
    }, $ordre);
}

function bloc_motifs_racc(?Jeu $j, ?array $depts, array $p, float $plafond): array
{
    $erreurs = $motifs = [];
    $total = 0;
    if ($j === null || $j->vide()) {
        $erreurs[] = 'Taux RACC Graphe absent pour ce mois.';
    } else {
        $j = filtrer_departements($j, $depts, ...DEPT_TOUS);
        $c = colonne_contenant($j, 'motif', 'ko', 'crinstall') ?? colonne_contenant($j, 'motf', 'ko', 'crinstall')
            ?? colonne_contenant($j, 'motif', 'ko');
        if ($c === null) {
            $erreurs[] = 'Taux RACC Graphe : colonne « motif KO crinstall » introuvable. ' . liste_colonnes($j);
        } else {
            [$motifs, $total] = repartition($j->valeurs($c));
        }
    }
    $rows = [];
    $montants = $ponds = 0.0;
    $pris = [];
    foreach (CHEF_MOTIFS_RACC as $i => [$prefixe]) {
        $k = $p["motif_racc.$i"];
        $trouves = [];
        $nb = 0;
        foreach ($motifs as $x => $m) {
            if (!isset($pris[$x]) && strpos(normaliser_motif($m['motif']), normaliser_motif($prefixe)) === 0) {
                $pris[$x] = true;
                $trouves[] = $m['motif'];
                $nb += $m['nombre'];
            }
        }
        $res = pct_exact($nb, $total) ?? 0.0;
        // Fichier présent sans aucun motif KO : 0 % d'échec, objectif atteint.
        $bonus = $erreurs ? null : bonus_atteint($res, $k['min'], $k['max']);
        $montant = $plafond * $k['ponderation'] / 100 * ($bonus ?? 0.0);
        $montants += $montant;
        $ponds += $k['ponderation'];
        $rows[] = ligne_chef(count($trouves) === 1 ? $trouves[0] : $prefixe, ['nombre' => $nb, 'resultat' => $res,
            'kpi_min' => $k['min'], 'kpi_max' => $k['max'], 'ponderation' => $k['ponderation'], 'bonus' => $bonus,
            'montant' => $montant, 'detail' => ['motifs_fichier' => $trouves]]);
    }
    return bloc_chef('racc_motifs', 'Taux RACC Graphe // Motif KO Crinstall (vides exclus)', 'motifs', $rows, $ponds,
        $montants, ['disponible' => !$erreurs, 'errors' => $erreurs, 'total_motifs' => $total, 'graphique' => $motifs]);
}

function bloc_perf_sav(array $s, array $p, float $plafond): array
{
    $q = $s['indicateur_sav']['q25_2'] ?? [];
    $audit = $s['indicateur_report_rdv']['delai_audit_pm'] ?? [];
    $ree = $s['indicateur_delai_ree']['delai_ree'] ?? [];
    // Valeurs exactes : l'arrondi d'affichage ne doit pas changer la prime.
    $valeurs = ['taux_cr_ok' => empty($q['total']) ? null : pct_exact($q['nombre'], $q['total']),
        'delai_audit_pm' => $audit['p90_jours_brut'] ?? null, 'delai_ree' => $ree['p90_jours_brut'] ?? null];
    $rows = [];
    $montants = $ponds = 0.0;
    foreach (CHEF_SAV as [$cle, $label, , , , $unite]) {
        $k = $p["sav.$cle"];
        $bonus = bonus_atteint($valeurs[$cle], $k['min'], $k['max']);
        $montant = $plafond * $k['ponderation'] / 100 * ($bonus ?? 0.0);
        $montants += $montant;
        $ponds += $k['ponderation'];
        $rows[] = ligne_chef($label, ['resultat' => $valeurs[$cle], 'kpi_min' => $k['min'], 'kpi_max' => $k['max'],
            'ponderation' => $k['ponderation'], 'bonus' => $bonus, 'montant' => $montant, 'unite' => $unite,
            'reutilise' => true, 'detail' => ['indicateur' => $cle]]);
    }
    return bloc_chef('sav_perf', 'Performance SAV', 'lignes', $rows, $ponds, $montants,
        ['disponible' => count(array_filter($valeurs, 'is_null')) < 3, 'reutilise_conducteur' => true]);
}

function bloc_motifs_sav(?Jeu $j, ?array $depts, array $p, float $plafond): array
{
    $erreurs = $alertes = $graphique = $inconnus = $parCode = [];
    $total = 0;
    if ($j === null || $j->vide()) {
        $erreurs[] = 'Comparaison Mainteneurs FTTH absent pour ce mois.';
    } else {
        $j = filtrer_departements($j, $depts, ...DEPT_TOUS);
        $c = colonne_contenant($j, 'cod', 'cltr', 'main') ?? colonne_contenant($j, 'cod', 'ctlr', 'main')
            ?? colonne_contenant($j, 'code', 'cloture', 'main');
        if ($c === null) {
            $erreurs[] = 'Comparaison Mainteneurs : colonne « Cod Cltr Main » introuvable. ' . liste_colonnes($j);
        } else {
            [$motifs, $total] = repartition($j->valeurs($c));
            foreach ($motifs as $m) {
                $code = strtoupper($m['motif']);
                $parCode["=$code"] = ($parCode["=$code"] ?? 0) + $m['nombre'];
            }
            // Un motif par libellé : plusieurs codes peuvent partager le même.
            foreach ($parCode as $code => $nb) {
                $code = substr($code, 1);
                $info = codes_cloture()[$code] ?? null;
                if ($info === null) {
                    $inconnus[] = ['code' => $code, 'nombre' => $nb];
                    $info = ['libelle' => "Code inconnu : $code", 'responsabilite' => 'Inconnue'];
                }
                $cle = '=' . $info['libelle'];
                $graphique[$cle] = $graphique[$cle] ?? ['motif' => $info['libelle'], 'nombre' => 0, 'codes' => [],
                    'responsabilite' => $info['responsabilite']];
                $graphique[$cle]['nombre'] += $nb;
                $graphique[$cle]['codes'][] = $code;
            }
            $graphique = array_map(function ($g) use ($total) {
                return $g + ['taux' => pourcentage($g['nombre'], $total)];
            }, trier_motifs(array_values($graphique)));
            if ($inconnus) {
                $alertes[] = count($inconnus) . ' code(s) sans correspondance dans le référentiel : '
                    . implode(', ', array_map(function ($c) {
                        return "{$c['code']} ({$c['nombre']})";
                    }, $inconnus))
                    . '. Ils restent comptés dans le total et apparaissent comme « Code inconnu ».';
            }
        }
    }
    $rows = [];
    $montants = $ponds = 0.0;
    foreach (CHEF_MOTIFS_SAV as $i => [$code]) {
        $k = $p["motif_sav.$i"];
        $nb = $parCode['=' . strtoupper($code)] ?? 0;
        $res = pct_exact($nb, $total) ?? 0.0;
        $bonus = $erreurs ? null : bonus_atteint($res, $k['min'], $k['max']);
        $montant = $plafond * $k['ponderation'] / 100 * ($bonus ?? 0.0);
        $montants += $montant;
        $ponds += $k['ponderation'];
        $rows[] = ligne_chef(codes_cloture()[strtoupper($code)]['libelle'] ?? $code, ['nombre' => $nb, 'resultat' => $res,
            'kpi_min' => $k['min'], 'kpi_max' => $k['max'], 'ponderation' => $k['ponderation'], 'bonus' => $bonus,
            'montant' => $montant, 'detail' => ['codes' => [$code]]]);
    }
    return bloc_chef('sav_motifs', 'Comparaison mainteneurs // Motifs de clôture SAV (vides exclus)', 'motifs', $rows,
        $ponds, $montants, ['disponible' => !$erreurs, 'errors' => $erreurs, 'warnings' => $alertes,
            'total_motifs' => $total, 'graphique' => $graphique, 'codes_inconnus' => $inconnus]);
}

function bloc_penalites(?Jeu $j, ?array $depts, ?array $section, array $p, float $plafond): array
{
    $erreurs = [];
    $reprise = $section !== null; // déjà calculé par la Prime Conducteur
    if (!$reprise) {
        if ($j === null || $j->vide()) {
            $erreurs[] = 'Fichier Pénalités absent pour ce mois : importez-le dans Données Zouheir.';
        } else {
            try {
                $section = analyser_penalites($j, $depts);
            } catch (ErreurMetier $e) {
                $erreurs[] = 'Pénalités : ' . $e->getMessage();
            }
        }
    }
    $cles = array_flip(TYPES_PENALITES);
    $rows = [];
    $montants = $ponds = 0.0;
    foreach (CHEF_PENALITES as [$type, $label]) {
        $k = $p["pen.$type"];
        $c = $section[$cles[strtolower($type)]] ?? null;
        $bonus = bonus_atteint($c['montant'] ?? null, $k['min'], $k['max']);
        $montant = $plafond * $k['ponderation'] / 100 * ($bonus ?? 0.0);
        $montants += $montant;
        $ponds += $k['ponderation'];
        $rows[] = ligne_chef($label, ['resultat' => $c['montant'] ?? null, 'nombre' => $c['nombre'] ?? null,
            'kpi_min' => $k['min'], 'kpi_max' => $k['max'], 'ponderation' => $k['ponderation'], 'bonus' => $bonus,
            'montant' => $montant, 'unite' => 'montant', 'reutilise' => $reprise, 'detail' => ['type_fichier' => $type]]);
    }
    return bloc_chef('penalites', 'Pénalités', 'lignes', $rows, $ponds, $montants,
        ['disponible' => !$erreurs, 'errors' => $erreurs]);
}

function somme(array $lignes, string $champ): float
{
    $t = 0.0;
    foreach ($lignes as $l) {
        $t += $l[$champ];
    }
    return arrondi($t);
}

function calculer_chef(array $sections, array $jeux, ?Jeu $penalites, ?array $depts, array $p): array
{
    $plafond = (float) $p['plafond']['valeur'];
    $groupe = function (string $cle, string $titre, string $somme, array $blocs) {
        return ['key' => $cle, 'title' => $titre, 'blocks' => $blocs, 'somme_label' => $somme,
            'ponderation' => somme($blocs, 'ponderation'), 'montant' => somme($blocs, 'montant')];
    };
    $groupes = [
        $groupe('racc', 'RACC', 'Somme Performance Racc',
            [bloc_rang1($sections, $p, $plafond), bloc_rang2($jeux['vol_racc'] ?? null, $depts, $p, $plafond)]),
        $groupe('racc_motifs', 'Taux racc graph // Motif Ko Crinstall', 'Somme Objectif',
            [bloc_motifs_racc($jeux['taux_racc_graphe'] ?? null, $depts, $p, $plafond)]),
        $groupe('sav', 'Comparaison mainteneur', 'Somme Performance SAV', [bloc_perf_sav($sections, $p, $plafond)]),
        $groupe('sav_motifs', 'Comparaison mainteneur', 'Somme Objectif',
            [bloc_motifs_sav($jeux['comparaison_mainteneurs_ftth'] ?? null, $depts, $p, $plafond)]),
        $groupe('penalites', 'Pénalités', 'Somme Pénalités',
            [bloc_penalites($penalites, $depts, $sections['penalites'] ?? null, $p, $plafond)]),
    ];
    $total = somme($groupes, 'montant');
    return ['plafond' => $plafond, 'groupes' => $groupes, 'total' => ['ponderation' => somme($groupes, 'ponderation'),
        'montant' => $total, 'prime' => min($total, $plafond)]];
}

/** Partie commune aux pages Chef et Zone : mois, figement, Prime Conducteur du même mois. */
function preparer_page(array $u, string $page, array $slots, array $depts, ?string $mois): array
{
    $perimetre = perimetre($u);
    $depts = departements_autorises($depts, $perimetre);
    $dispo = mois_des_sources($slots);
    if ($mois !== null && !in_array($mois, $dispo, true)) {
        throw new ErreurMetier('Mois non disponible dans Données Zouheir.');
    }
    $mois = $mois ?? ($dispo[0] ?? null);
    $fige = mois_fige($page, $mois);
    $r = ['perimetre' => $perimetre, 'depts' => $depts, 'mois_dispo' => $dispo, 'mois' => $mois, 'fige' => $fige,
        'conserve' => $fige ? resultat_fige($fige, $depts ?? []) : null, 'conducteur' => null, 'erreur' => null, 'jeux' => []];
    if ($r['conserve'] !== null) {
        $r['conserve']['meta']['fige'] = info_figement($fige);
        return $r;
    }
    if (in_array($mois, mois_des_sources(sources_calculees()), true)) {
        try {
            $r['conducteur'] = calculer_prime($depts, $mois, [], [], $perimetre, $r['jeux']);
        } catch (ErreurMetier $e) {
            $r['erreur'] = $e->getMessage();
        }
    }
    return $r;
}

/** Départements proposés, complétés par une source et limités au périmètre. */
function departements_proposes(array $page, ?Jeu $j, string $colonne): array
{
    $d = $page['conducteur']['meta']['departements_disponibles'] ?? [];
    foreach ($j !== null && $j->a($colonne) ? $j->valeurs($colonne) : [] as $v) {
        $n = entier($v);
        if ($n !== null && isset(DEPARTEMENTS[$n])) {
            $d[] = $n;
        }
    }
    $d = array_unique($d);
    if ($page['perimetre'] !== null) {
        $d = array_intersect($d, $page['perimetre']);
    }
    sort($d);
    return $d;
}

function chef_du_compte(array $u, array $depts, ?string $mois): array
{
    $complements = sources_de_categorie('chef');
    $x = preparer_page($u, 'chef', array_merge(sources_calculees(), $complements), $depts, $mois);
    if ($x['conserve'] !== null) {
        $x['conserve']['meta']['conducteur_erreurs'] = (object) ($x['conserve']['meta']['conducteur_erreurs'] ?? []);
        return $x['conserve'];
    }
    $mois = $x['mois'];
    $penalites = $x['jeux']['penalites'] ?? null;
    if ($penalites === null && in_array($mois, mois_des_sources($complements), true)) {
        $penalites = charger_jeu('penalites', $mois);
    }
    $data = calculer_chef($x['conducteur']['sections'] ?? [], $x['jeux'], $penalites, $x['depts'], baremes_effectifs('chef', $mois));
    $erreur = function (array $bloc) {
        foreach ($bloc['errors'] ?? [] as $e) {
            if (stripos($e, 'absent') === false) {
                return $e;
            }
        }
        return null;
    };
    $g = $data['groupes'];
    $data['sources'] = etat_fichiers_page(CHEF_SOURCES, $mois, [
        'Rang 2 et + (zone contrat 2023)' => $erreur($g[0]['blocks'][1]),
        'Motifs KO RACC' => $erreur($g[1]['blocks'][0]), 'Motifs SAV' => $erreur($g[3]['blocks'][0])]);
    $chargees = array_keys(array_diff_key($x['jeux'], $penalites !== null ? ['penalites' => 1] : []));
    sort($chargees);
    $data['meta'] = ['period' => $mois, 'periods_disponibles' => $x['mois_dispo'], 'departements' => $x['depts'],
        'departements_disponibles' => departements_proposes($x, $penalites, 'DEPARTEMENT'), 'perimetre' => $x['perimetre'],
        'conducteur_disponible' => $x['conducteur'] !== null,
        'conducteur_erreurs' => (object) ($x['conducteur']['meta']['errors'] ?? []), 'conducteur_erreur' => $x['erreur'],
        'sources_chargees' => array_merge($chargees, $penalites !== null ? ['penalites'] : []),
        'fige' => info_figement($x['fige'])];
    if ($x['fige']) {
        conserver_resultat($x['fige'], $x['depts'] ?? [], $data);
    }
    return $data;
}
