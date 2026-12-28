<?php
/**
 * Prime Conducteur : assemble les indicateurs d'un même mois.
 * Les pages Chef d'équipe et Responsable de zone partent de ce résultat.
 */
declare(strict_types=1);

/** indicateur => source ; un mois n'est jamais complété par un autre mois. */
const PRIME_SOURCES = [
    'indicateur_racc_par_rang' => 'vol_racc',
    'indicateur_racc_global' => 'taux_racc_graphe',
    'indicateur_delai_1er_rdv' => 'prime_p1_p2',
    'indicateur_gem_nok' => 'prime_gem_nok',
    'indicateur_satcli_ok' => 'taux_5_racc_ok',
    'indicateur_satcli_nok' => 'taux_5_racc_nok',
    'indicateur_sav' => 'comparaison_mainteneurs_ftth',
    'indicateur_report_rdv' => 'delais_audit_ftth',
    'indicateur_delai_ree' => 'delais_audit_ftth',
];
const PRIME_CALCULS = [
    'indicateur_racc_par_rang' => 'analyser_rangs',
    'indicateur_racc_global' => 'analyser_migration',
    'indicateur_delai_1er_rdv' => 'analyser_p1_p2',
    'indicateur_gem_nok' => 'analyser_gem',
    'indicateur_satcli_ok' => 'analyser_satcli_ok',
    'indicateur_satcli_nok' => 'analyser_satcli_nok',
    'indicateur_sav' => 'analyser_sav',
    'indicateur_report_rdv' => 'analyser_audit',
];
/** Exports TCD historiques : contrôle affiché à part, jamais additionné. */
const PRIME_CONTROLES = ['indicateur_delai_1er_rdv' => 'delais_1er_rdv_tcd', 'indicateur_gem_nok' => 'gem_nok_tcd'];
/** REE : première de ces sources qui contient la colonne « délai jour décimal ». */
const SOURCES_REE = ['delais_audit_ftth', 'new_tcd_report'];
/** source complémentaire => calcul ; absente, la ligne reste vide. */
const PRIME_COMPLEMENTS = ['penalites' => 'analyser_penalites', 'fraude_pto' => 'analyser_fraude',
    'absence_technicien' => 'analyser_absence'];

/**
 * @param int[]|null $depts départements choisis (null = tous)
 * @param array<string,Jeu> $jeux reçoit les jeux chargés, pour être réutilisés
 */
function calculer_prime(?array $depts, ?string $mois, array $samRacc, array $samSav, ?array $perimetre, array &$jeux = []): array
{
    $etat = etat_sources(sources_calculees());
    $moisDispo = mois_des_sources(sources_calculees());
    if ($mois !== null && !in_array($mois, $moisDispo, true)) {
        throw new ErreurMetier('Mois non disponible dans Données Zouheir.');
    }
    $mois = $mois ?? ($moisDispo[0] ?? null);
    $presentes = [];
    foreach ($etat as $s) {
        if ($mois !== null && in_array($mois, $s['periods'], true)) {
            $presentes[] = $s['slot'];
        }
    }
    sort($presentes);
    $samedis = samedis_du_mois($mois);
    foreach ([&$samRacc, &$samSav] as &$s) {
        $s = array_values(array_unique($s));
        sort($s);
    }
    unset($s);
    $hors = array_unique(array_diff(array_merge($samRacc, $samSav), $samedis));
    if ($hors) {
        sort($hors);
        throw new ErreurMetier("Samedi(s) hors du mois $mois : " . implode(', ', $hors) . '.');
    }

    $charger = function (string $slot) use (&$jeux, $mois): Jeu {
        if (!isset($jeux[$slot])) {
            $jeux[$slot] = charger_jeu($slot, $mois);
        }
        return $jeux[$slot];
    };
    $sections = $erreurs = $erreursSamedis = $chargees = $manquantes = $effectives = $controles = $dispo = [];

    foreach (PRIME_CALCULS as $indicateur => $calcul) {
        $slot = PRIME_SOURCES[$indicateur];
        $sections[$indicateur] = null;
        if (!in_array($slot, $presentes, true)) {
            $manquantes[] = $slot;
            continue;
        }
        $jeu = $charger($slot);
        $dispo += departements_du_jeu($jeu);
        try {
            $sections[$indicateur] = $calcul($jeu, $depts);
            $chargees[] = $slot;
            $effectives[$indicateur] = $slot;
        } catch (ErreurMetier $e) { // fichier incompatible : signalé, jamais remplacé par une valeur inventée
            $erreurs[$slot] = $e->getMessage();
        }
    }

    $sections['indicateur_delai_ree'] = null;
    $essais = [];
    foreach (array_intersect(SOURCES_REE, $presentes) as $slot) {
        try {
            $sections['indicateur_delai_ree'] = analyser_ree($charger($slot), $depts);
            $effectives['indicateur_delai_ree'] = $slot;
            break;
        } catch (ErreurMetier $e) {
            $essais[$slot === 'new_tcd_report' ? $slot : 'ree'] = $e->getMessage();
        }
    }
    if (!isset($effectives['indicateur_delai_ree'])) {
        $essais ? $erreurs += $essais : $manquantes[] = 'new_tcd_report';
    }

    foreach (PRIME_CONTROLES as $indicateur => $slot) {
        if (!in_array($slot, $presentes, true)) {
            continue;
        }
        $jeu = $charger($slot);
        $dispo += departements_du_jeu($jeu);
        try {
            $calcul = PRIME_CALCULS[$indicateur];
            $controles[$slot] = ['state' => 'calculable', 'value' => $calcul($jeu, $depts),
                'role' => 'contrôle indépendant, sans double comptage'];
        } catch (ErreurMetier $e) {
            $controles[$slot] = ['state' => 'format_tcd_distinct',
                'role' => 'Source historique conservée ; calcul non assimilé au fichier Prime'];
        }
    }
    if (in_array('new_tcd_report', $presentes, true)) {
        $controles['new_tcd_report'] = ['state' => 'historic_import_kept',
            'role' => "Export historique conservé ; REE utilise la même source que l'Audit PM"];
    }

    $sections['samedi_travaille'] = ['racc' => null, 'sav' => null];
    foreach ([['racc', 'taux_racc_graphe', 'analyser_samedi_racc', $samRacc],
        ['sav', 'comparaison_mainteneurs_ftth', 'analyser_samedi_sav', $samSav]] as [$cle, $slot, $calcul, $choisis]) {
        if (in_array($slot, $presentes, true)) {
            try {
                $sections['samedi_travaille'][$cle] = $calcul($charger($slot), $samedis, $choisis, $depts);
            } catch (ErreurMetier $e) {
                $erreursSamedis[$cle] = $e->getMessage();
            }
        }
    }

    $complements = [];
    foreach (PRIME_COMPLEMENTS as $slot => $calcul) {
        $sections[$slot] = null;
        $complements["{$slot}_disponible"] = source_presente($slot, $mois);
        if ($complements["{$slot}_disponible"]) {
            try {
                $sections[$slot] = $calcul($charger($slot), $depts);
            } catch (ErreurMetier $e) {
                $erreurs[$slot] = $e->getMessage();
            }
        }
    }

    sort($dispo);
    return [
        'meta' => [
            'files_loaded' => $chargees, 'files_missing' => $manquantes,
            'files_in_db' => array_column(array_filter($etat, function ($s) {
                return $s['nb_rows'] > 0;
            }), 'slot'),
            'errors' => $erreurs, 'source' => 'zouhir',
            'departement' => $depts && count($depts) === 1 ? $depts[0] : null, 'departements' => $depts,
            'samedis_disponibles' => $samedis, 'samedis_racc' => $samRacc, 'samedis_sav' => $samSav,
            'samedis_errors' => $erreursSamedis,
            'expected_sources' => count($etat), 'sources_status' => $etat, 'sources_in_period' => $presentes,
            'periods_disponibles' => $moisDispo, 'period' => $mois,
            'sources' => PRIME_SOURCES, 'control_sources' => PRIME_CONTROLES,
            'source_checks' => $controles, 'source_effective' => $effectives,
            'departements_disponibles' => $perimetre === null ? $dispo : array_values(array_intersect($dispo, $perimetre)),
            'perimetre' => $perimetre,
        ] + $complements,
        'sections' => $sections,
    ];
}

/** Prime Conducteur d'un compte : périmètre, barèmes et mois figé compris. */
function prime_du_compte(array $u, array $depts, ?string $mois, array $samRacc, array $samSav): array
{
    $perimetre = perimetre($u);
    $depts = departements_autorises($depts, $perimetre);
    $samRacc = array_unique($samRacc);
    $samSav = array_unique($samSav);
    // Les samedis choisis font partie de la sélection conservée d'un mois figé.
    $selection = array_merge($depts ?? [], preg_filter('/^/', 'R', $samRacc), preg_filter('/^/', 'S', $samSav));
    $mois = $mois ?? (mois_des_sources(sources_calculees())[0] ?? null);
    $fige = mois_fige('prime', $mois);
    $data = $fige ? resultat_fige($fige, $selection) : null;
    if ($data === null) {
        $data = calculer_prime($depts, $mois, $samRacc, $samSav, $perimetre);
        $data['meta']['parametres'] = baremes_effectifs('prime', $mois);
        $data['meta']['fige'] = info_figement($fige);
        if ($fige) {
            conserver_resultat($fige, $selection, objets_prime($data));
        }
    }
    $data['meta']['fige'] = info_figement($fige);
    return objets_prime($data);
}

/** Les dictionnaires vides doivent rester {} en JSON, et non []. */
function objets_prime(array $data): array
{
    foreach (['errors', 'samedis_errors', 'source_checks', 'source_effective'] as $k) {
        $data['meta'][$k] = (object) ($data['meta'][$k] ?? []);
    }
    return $data;
}

/**
 * Bonus atteint, de 0 à 1 : interpolation entre KPI MIN et KPI MAX.
 * MIN > MAX : plus bas = mieux. Valeur égale au MIN : 10 %.
 */
function bonus_atteint(?float $v, float $min, float $max): ?float
{
    if ($v === null) {
        return null;
    }
    $sens = $min > $max ? -1 : 1;
    if ($sens * $v < $sens * $min) {
        return 0.0;
    }
    if ($v === $min) {
        return 0.10;
    }
    return $sens * $v >= $sens * $max ? 1.0 : ($v - $min) / ($max - $min);
}

/** Pourcentage exact : l'arrondi n'a lieu qu'à l'affichage. */
function pct_exact(float $num, float $den): ?float
{
    return $den == 0.0 ? null : $num / $den * 100;
}

function arrondi_ou_null(?float $v): ?float
{
    return $v === null ? null : arrondi($v);
}
