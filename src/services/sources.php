<?php
/**
 * Fichiers mensuels de « Données Zouheir » : catalogue, reconnaissance,
 * état des imports et lecture.
 *
 * Catégories : zouhir et prime_extra = les 11 sources de la Prime Conducteur ;
 * chef = sources complémentaires ; archive = stockage seul, hors calcul.
 */
declare(strict_types=1);

/** Ordre d'affichage. « noms » : morceaux du nom de fichier ; « signature » : colonnes caractéristiques. */
const SOURCES = [
    'vol_racc' => [
        'categorie' => 'zouhir',
        'label' => 'Volume RACC',
        'description' => 'Volume RACC (Zone_statut prise, RANG_RDV…)',
        'noms' => ['vol racc'],
        'signature' => ['RANG_RDV (copie)', 'Type process cmd', 'Zone_statut prise'],
        'colonne_mois' => 'Cohorte rdv racc',
    ],
    'comparaison_mainteneurs_ftth' => [
        'categorie' => 'zouhir',
        'label' => 'Comparaison Mainteneurs FTTH',
        'description' => 'Comparaison des mainteneurs FTTH',
        'noms' => ['comparaison mainteneurs'],
        'signature' => ['Inter Sans Client', 'Périodicité RDV Client (Quoti)', 'Vision contractuel/pilotage'],
        'colonne_mois' => 'Choix cohorte',
    ],
    'gem_nok_tcd' => [
        'categorie' => 'zouhir',
        'label' => 'GEM NOK TCD',
        'description' => 'Taux de transformation GEM (NOK)',
        'noms' => ['gem nok'],
        'signature' => ['ACQT_CR_INST_LAST_CRINSTALL_MNT', 'Flg Gem', 'TX GEM NOK'],
        'colonne_mois' => 'Cohorte date rdv racc',
    ],
    'delais_audit_ftth' => [
        'categorie' => 'zouhir',
        'label' => 'Graphe Délais Audit FTTH',
        'description' => 'Délais d\'audit FTTH (Q25.5)',
        'noms' => ['audit ftth', 'q25.5', 'q25-5'],
        'signature' => ['Cohorte cloture gir', 'Numero Gir', 'Numero Ic'],
        'colonne_mois' => 'Cohorte cloture gir',
    ],
    'delais_1er_rdv_tcd' => [
        'categorie' => 'zouhir',
        'label' => 'TCD Délais du 1er RDV',
        'description' => 'Délais du 1er RDV d\'installation',
        'noms' => ['1er rdv', 'premier rdv'],
        'signature' => ['INSTALLATEUR TIS', 'RDV passé', 'Titre KPI'],
        'colonne_mois' => 'Cohorte date de  RDV racc',
    ],
    'taux_5_racc_nok' => [
        'categorie' => 'zouhir',
        'label' => 'Taux de 5 RACC NOK',
        'description' => 'Taux de 5 RACC NOK (TCD)',
        'noms' => ['5 racc nok', 'racc nok tcd'],
        'signature' => [],
        'colonne_mois' => 'Cohorte RDV RACC',
    ],
    'taux_5_racc_ok' => [
        'categorie' => 'zouhir',
        'label' => 'Taux de 5 RACC OK',
        'description' => 'Taux de 5 RACC OK (TCD)',
        'noms' => ['5 racc ok', 'racc ok tcd'],
        'signature' => [],
        'colonne_mois' => 'Cohorte RDV RACC',
    ],
    'taux_racc_graphe' => [
        'categorie' => 'zouhir',
        'label' => 'Taux RACC Graphe',
        'description' => 'Taux RACC (graphe global)',
        'noms' => ['racc graphe'],
        'signature' => ['Attribut CR Tecnow (code)', 'GRP STATUT CRINSTALL CONTEXTE', 'Statut CR'],
        'colonne_mois' => 'Anneemois Rdv Racc',
    ],
    'new_tcd_report' => [
        'categorie' => 'zouhir',
        'label' => 'New TCD Report',
        'description' => 'Rapport TCD (taux de report)',
        'noms' => ['new tcd report', 'tcd report'],
        'signature' => ['Denominateur', 'Taux de report', 'numérateur'],
        'colonne_mois' => 'Cohorte',
    ],
    'prime_p1_p2' => [
        'categorie' => 'prime_extra',
        'label' => 'Prime — Taux P1 / P2',
        'description' => 'Performance P1.xlsx (Score client, Statut, Début planifié). Mois détectés automatiquement.',
        'noms' => ['performance p1', 'performance p2'],
        'signature' => ['Ordre de travail: Score client', 'Statut'],
    ],
    'prime_gem_nok' => [
        'categorie' => 'prime_extra',
        'label' => 'Prime — GEM NOK',
        'description' => 'Transformation GEM (TERMINEE_OK / TERMINEE_NOK) : choisir le mois d\'import.',
        'noms' => ['prime gem nok', 'transformation gem'],
        'signature' => ['TERMINEE_NOK', 'TERMINEE_OK'],
    ],
    'penalites' => [
        'categorie' => 'chef',
        'label' => 'Pénalités (Conducteur et Chef d\'équipe)',
        'description' => 'Pénalités (Malfaçons, Audits, Check-voisinage, Taux de coupure) : total de la colonne MONTANT par type et département. Fichier sans date : choisir le mois d\'import.',
        'noms' => ['penalite', 'penalites'],
        'signature' => ['EPS', 'MONTANT', 'PENALITE'],
        'mois_a_choisir' => true,
        'court' => 'Pénalités',
        'colonnes_requises' => ['PENALITE', 'DEPARTEMENT', 'MONTANT'],
    ],
    'fraude_pto' => [
        'categorie' => 'chef',
        'label' => 'Fraude PTO (Responsable de zone)',
        'description' => 'Fraude PTO : taux = valeurs à 1 / valeurs renseignées de la colonne « Taux des PTO incohérentes ». Mois lu dans la colonne « Cohorte ».',
        'noms' => ['fraude pto', 'fraude_pto', 'fraude'],
        'signature' => ['PTO magouille', 'Type Modele Deep', 'Volume PTO MAGOUILLE'],
        'colonne_mois' => 'Cohorte',
        'court' => 'Fraude PTO',
    ],
    'taux_declenche' => [
        'categorie' => 'chef',
        'label' => 'Taux déclenché (Responsable de zone)',
        'description' => 'Taux déclenché : Σ déclenchements réels (colonne True) / Σ Nombre, par département. Fichier sans date : choisir le mois d\'import.',
        'noms' => ['taux de declenche', 'taux declenche', 'declenche', 'declench'],
        'signature' => ['False', 'Nombre', 'True'],
        'mois_a_choisir' => true,
        'court' => 'Taux déclenché',
        'colonnes_requises' => ['Département', 'Nombre'],
    ],
    'absence_technicien' => [
        'categorie' => 'chef',
        'label' => 'Absence technicien (Prime Conducteur)',
        'description' => 'Absence technicien : nombre d\'absences des départements choisis / nombre total du mois (tous départements). Mois lu dans la colonne « Mois ».',
        'noms' => ['absence technicien', 'absence_technicien', 'absences techniciens', 'absences_techniciens', 'absence tech'],
        'signature' => ['Departement', 'Mois', 'Nombre'],
        'colonne_mois' => 'Mois',
        'court' => 'Absence technicien',
        'colonnes_requises' => ['Mois', 'Departement', 'Nombre'],
    ],
    'taux_de_report' => [
        'categorie' => 'archive',
        'label' => 'Taux de report (stockage seul)',
        'description' => 'TauxDeReport : conservé en base pour consultation/export. N\'entre dans aucun calcul de Prime ni d\'indicateur.',
        'noms' => ['taux de report', 'tauxdereport', 'taux report'],
        'signature' => ['Taux notation 4-5', 'Valr Not Glbl', 'nb notation 5'],
        'colonne_mois' => 'Cohorte RDV RACC',
    ],
];

/** Page Chef d'équipe : source, fichier attendu, indicateurs alimentés. */
const CHEF_SOURCES = [
    ['vol_racc', 'Volume RACC', ['Rang 1 par barème', 'Rang 2 et + (zone contrat 2023)']],
    ['taux_racc_graphe', 'Taux RACC Graphe', ['Motifs KO RACC']],
    ['comparaison_mainteneurs_ftth', 'Comparaison Mainteneurs FTTH', ['Taux de CR OK', 'Motifs SAV']],
    ['delais_audit_ftth', 'Graphe Délais Audit FTTH', ['Délai Audit PM', 'Délai remis en état']],
    ['penalites', 'Pénalités', ['MALFACONS', 'AUDITS', 'Check-voisinage', 'Taux de coupure']],
];

/** Page Responsable de zone. */
const ZONE_SOURCES = [
    ['taux_racc_graphe', 'Taux RACC Graphe', ['Performance global', 'Performance Brassage PM', 'Migration']],
    ['prime_p1_p2', 'Prime — Taux P1 / P2', ['P1', 'P2']],
    ['delais_1er_rdv_tcd', 'TCD Délais du 1er RDV', ['Délai de prise RDV d’installation']],
    ['taux_5_racc_ok', 'Taux de 5 RACC OK', ['Satcli ( sur RDV OK)']],
    ['taux_5_racc_nok', 'Taux de 5 RACC NOK', ['Satcli ( sur RDV NOK)']],
    ['prime_gem_nok', 'Taux transformation (Prime — GEM NOK)', ['transformation des GEM']],
    ['taux_declenche', 'Taux déclenché', ['Taux déclenché']],
    ['comparaison_mainteneurs_ftth', 'Comparaison Mainteneurs FTTH', ['Taux de CR OK', 'Délai de prise RDV SAV', 'CLIENTS TRES INSATISFAIT']],
    ['delais_audit_ftth', 'Graphe Délais Audit FTTH', ['Délai de traitement Audit PM', 'Délai traitement remis en etat']],
    ['penalites', 'Pénalités', ['MALFACONS', 'AUDITS', 'Check-voisinage', 'Taux de coupure']],
    ['fraude_pto', 'Fraude PTO', ['Fraude PTO']],
];

const COLONNES_DEPARTEMENT = ['Code Departement', 'Code departement', 'Departement', 'Département',
    'Code département', 'CODE_DEPARTEMENT', 'DEPARTEMENT'];

/** @return string[] sources des catégories demandées, dans l'ordre d'affichage */
function sources_de_categorie(string ...$categories): array
{
    $r = [];
    foreach (SOURCES as $slot => $s) {
        if (in_array($s['categorie'], $categories, true)) {
            $r[] = $slot;
        }
    }
    return $r;
}

/** Les 11 sources de la Prime Conducteur. */
function sources_calculees(): array
{
    return sources_de_categorie('zouhir', 'prime_extra');
}

function a_pour_categorie(string $slot, string ...$categories): bool
{
    return isset(SOURCES[$slot]) && in_array(SOURCES[$slot]['categorie'], $categories, true);
}

// --------------------------------------------------------------------------
// Reconnaissance d'un fichier
// --------------------------------------------------------------------------
function detecter_par_nom(string $nom): ?string
{
    $nom = normaliser($nom);
    // Les noms Prime, plus précis, passent avant les noms historiques.
    foreach (sources_de_categorie('prime_extra') as $slot) {
        foreach (SOURCES[$slot]['noms'] as $motif) {
            if (strpos($nom, normaliser($motif)) !== false) {
                return $slot;
            }
        }
    }
    foreach (['archive', 'chef', 'zouhir'] as $categorie) {
        foreach (sources_de_categorie($categorie) as $slot) {
            foreach (SOURCES[$slot]['noms'] as $motif) {
                if (strpos($nom, normaliser($motif)) !== false) {
                    return $slot;
                }
            }
        }
    }
    return null;
}

function detecter_par_colonnes(array $colonnes): ?string
{
    $norm = array_flip(array_map('normaliser', $colonnes));
    if (isset($norm['statut'])) {
        foreach (array_keys($norm) as $c) {
            if (strpos((string) $c, 'score client') !== false) {
                return 'prime_p1_p2';
            }
        }
    }
    if (isset($norm['terminee_ok'], $norm['terminee_nok'])) {
        return 'prime_gem_nok';
    }
    $meilleur = null;
    $max = 1; // au moins 2 colonnes caractéristiques
    foreach (['zouhir', 'chef', 'archive'] as $categorie) {
        foreach (sources_de_categorie($categorie) as $slot) {
            $n = count(array_intersect(SOURCES[$slot]['signature'], $colonnes));
            if ($n > $max) {
                [$meilleur, $max] = [$slot, $n];
            }
        }
    }
    return $meilleur;
}

function detecter_source(string $nom, array $colonnes): string
{
    $parColonnes = detecter_par_colonnes($colonnes);
    // Les colonnes priment pour les deux fichiers Prime ; un export TCD
    // historique ne doit pas être rangé avec eux à cause de son seul nom.
    if (strpos(normaliser($nom), 'tcd') === false && $parColonnes !== null
        && a_pour_categorie($parColonnes, 'prime_extra')) {
        return $parColonnes;
    }
    $slot = detecter_par_nom($nom);
    if ($slot !== null) {
        if (a_pour_categorie($slot, 'prime_extra') && $parColonnes !== $slot) {
            throw new ErreurMetier("Le nom « $nom » désigne " . SOURCES[$slot]['label'] . ', mais les '
                . "colonnes attendues sont absentes. Aucune donnée n'a été remplacée.");
        }
        return $slot;
    }
    if ($parColonnes !== null) {
        return $parColonnes;
    }
    throw new ErreurMetier("Fichier non reconnu : '$nom' ne correspond à aucun des 11 fichiers attendus ("
        . implode(', ', array_column(SOURCES, 'label')) . "). Vérifiez qu'il s'agit bien du bon fichier.");
}

// --------------------------------------------------------------------------
// État des imports
// --------------------------------------------------------------------------
/** @param string[]|null $seulement */
function etat_sources(?array $seulement = null): array
{
    static $agregats = null;
    if ($agregats === null) {
        $agregats = [];
        foreach (lignes('SELECT a.*, l.file_name FROM (
                SELECT source_slot, period, COUNT(*) nb, MAX(imported_at) date_import, MAX(last_import_id) import_id
                FROM zouhir_data GROUP BY source_slot, period) a
            LEFT JOIN import_log l ON l.id = a.import_id ORDER BY a.period DESC') as $l) {
            $agregats[$l['source_slot']][] = ['period' => $l['period'], 'nb_rows' => (int) $l['nb'],
                'last_import' => iso($l['date_import']), 'file_name' => $l['file_name']];
        }
    }
    $res = [];
    foreach (SOURCES as $slot => $s) {
        if ($seulement !== null && !in_array($slot, $seulement, true)) {
            continue;
        }
        $mois = $agregats[$slot] ?? [];
        $dates = array_filter(array_column($mois, 'last_import'));
        $dated = array_values(array_filter($mois, function ($m) {
            return (string) $m['period'] !== '';
        }));
        $total = array_sum(array_column($mois, 'nb_rows'));
        $res[] = [
            'slot' => $slot, 'label' => $s['label'], 'description' => $s['description'],
            'category' => $s['categorie'], 'computed' => $s['categorie'] !== 'archive',
            'nb_rows' => $total, 'last_import' => $dates ? max($dates) : null,
            'periods' => array_column($dated, 'period'), 'months' => $dated,
            'undated_rows' => $total - array_sum(array_column($dated, 'nb_rows')),
        ];
    }
    return $res;
}

/** Mois importés, du plus récent au plus ancien. */
function mois_des_sources(array $slots): array
{
    $mois = [];
    foreach (etat_sources($slots) as $s) {
        $mois = array_merge($mois, $s['periods']);
    }
    $mois = array_values(array_unique($mois));
    rsort($mois);
    return $mois;
}

function source_presente(string $slot, ?string $mois): bool
{
    return $mois !== null && in_array($mois, mois_des_sources([$slot]), true);
}

/** État des fichiers nécessaires à une page : disponible, manquant ou à vérifier. */
function etat_fichiers_page(array $requis, ?string $mois, array $erreurs): array
{
    $r = [];
    foreach ($requis as [$slot, $fichier, $indicateurs]) {
        $pb = [];
        foreach ($indicateurs as $i) {
            if (!empty($erreurs[$i])) {
                $pb[] = "$i : {$erreurs[$i]}";
            }
        }
        [$statut, $message] = ['disponible', null];
        if (!source_presente($slot, $mois)) {
            $statut = 'manquant';
            $message = "Importez le fichier « $fichier » pour " . ($mois ?? 'le mois choisi') . ' dans Données '
                . 'Zouheir. Les indicateurs concernés restent sans résultat.';
        } elseif ($pb) {
            [$statut, $message] = ['a_verifier', implode(' · ', $pb)];
        }
        $r[] = ['slot' => $slot, 'fichier' => $fichier, 'libelle_source' => SOURCES[$slot]['label'],
            'indicateurs' => $indicateurs, 'statut' => $statut, 'message' => $message];
    }
    return $r;
}

// --------------------------------------------------------------------------
// Parcours paginé
// --------------------------------------------------------------------------
/** Lignes de zouhir_data par paquets, sans tout charger en mémoire. */
function parcourir_lignes(string $where, array $params, string $colonnes = 'id, row_data'): Generator
{
    $dernier = 0;
    do {
        $l = lignes("SELECT $colonnes FROM zouhir_data WHERE $where AND id > ? ORDER BY id LIMIT 2000",
            array_merge($params, [$dernier]));
        foreach ($l as $x) {
            yield $x;
        }
        $dernier = $l ? (int) end($l)['id'] : 0;
    } while (count($l) === 2000);
}

/** Compare deux cellules : vides à la fin, nombres avant textes. */
function comparer_cellules($a, $b): int
{
    if ($a === null || $b === null) {
        return ($a === null) <=> ($b === null);
    }
    if (is_string($a) !== is_string($b)) {
        return is_string($a) <=> is_string($b);
    }
    return is_string($a) ? strcmp($a, $b) : $a <=> $b;
}

function parcourir_source(string $slot, array $f): array
{
    $where = 'source_slot = ?';
    $params = [$slot];
    if ($f['departement'] !== null) {
        $where .= ' AND departement = ?';
        $params[] = $f['departement'];
    }
    if ($f['perimetre'] !== null) {
        $where .= ' AND departement IN (' . marqueurs(count($f['perimetre'])) . ')';
        $params = array_merge($params, $f['perimetre']);
    }
    if ((string) $f['period'] !== '') {
        $where .= ' AND period = ?';
        $params[] = $f['period'];
    }
    $avant = (int) valeur("SELECT COUNT(*) FROM zouhir_data WHERE $where", $params);
    $premier = lire_json(valeur("SELECT row_data FROM zouhir_data WHERE $where ORDER BY id LIMIT 1", $params));
    $debut = ($f['page'] - 1) * $f['page_size'];
    $recherche = mb_strtolower((string) $f['search']);
    $tri = (string) $f['sort_col'];
    if ($recherche === '' && $tri === '') {
        $total = $avant;
        $rows = array_map('lire_json', colonne("SELECT row_data FROM zouhir_data WHERE $where ORDER BY id
            LIMIT {$f['page_size']} OFFSET $debut", $params));
        $colonnes = array_keys($premier ?? []);
    } else {
        // Recherche ou tri libre : on ne garde en mémoire que l'identifiant et la valeur triée.
        $ids = [];
        foreach (parcourir_lignes($where, $params) as $l) {
            $r = lire_json($l['row_data']);
            if ($recherche !== '') {
                $trouve = false;
                foreach ($r as $v) {
                    if (strpos(mb_strtolower(texte($v)), $recherche) !== false) {
                        $trouve = true;
                        break;
                    }
                }
                if (!$trouve) {
                    continue;
                }
            }
            if (!$ids) {
                $premier = $r;
            }
            $ids[] = [(int) $l['id'], $r[$tri] ?? null, count($ids)];
        }
        if ($tri !== '' && $ids && array_key_exists($tri, $premier)) {
            $sens = $f['sort_dir'] === 'desc' ? -1 : 1;
            usort($ids, function ($a, $b) use ($sens) {
                return $sens * comparer_cellules($a[1], $b[1]) ?: $a[2] <=> $b[2];
            });
        }
        $total = count($ids);
        $rows = [];
        $page = array_column(array_slice($ids, $debut, $f['page_size']), 0);
        if ($page) {
            $parId = [];
            foreach (lignes('SELECT id, row_data FROM zouhir_data WHERE id IN (' . marqueurs(count($page)) . ')', $page) as $l) {
                $parId[$l['id']] = lire_json($l['row_data']);
            }
            foreach ($page as $id) {
                $rows[] = $parId[$id];
            }
        }
        $colonnes = array_keys($rows && $debut === 0 ? $rows[0] : ($premier ?? []));
    }
    return ['slot' => $slot, 'label' => SOURCES[$slot]['label'], 'columns' => array_map('strval', $colonnes),
        'rows' => array_map(function ($r) {
            return (object) $r;
        }, $rows),
        'total' => $total, 'total_avant_recherche' => $avant, 'page' => $f['page'],
        'page_size' => $f['page_size'], 'nb_pages' => max(1, (int) ceil($total / $f['page_size']))];
}

// --------------------------------------------------------------------------
// Purge (manuelle, désactivée par défaut : ENABLE_MANUAL_PURGE)
// --------------------------------------------------------------------------
/** Ce que supprimerait une purge gardant les $garder mois les plus récents de chaque source. */
function plan_purge(int $garder): array
{
    $plan = [];
    foreach (etat_sources() as $s) {
        $trop = array_slice($s['months'], $garder);
        if ($trop) {
            $plan[] = ['slot' => $s['slot'], 'label' => $s['label'],
                'periods_gardees' => array_slice($s['periods'], 0, $garder),
                'periods_supprimees' => array_column($trop, 'period'),
                'nb_lignes_a_supprimer' => array_sum(array_column($trop, 'nb_rows'))];
        }
    }
    return $plan;
}

function purger(int $garder): array
{
    $plan = plan_purge($garder);
    transaction(function () use ($plan) {
        foreach ($plan as $p) {
            requete('DELETE FROM zouhir_data WHERE source_slot = ? AND period IN ('
                . marqueurs(count($p['periods_supprimees'])) . ')', array_merge([$p['slot']], $p['periods_supprimees']));
        }
    });
    return $plan;
}
