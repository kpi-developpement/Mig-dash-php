<?php
/**
 * Barèmes des trois pages Prime (KPI MIN / MAX, pondération, bonus max, plafond)
 * et figement mensuel.
 *
 * Les valeurs par défaut sont ici ; seules les modifications sont en base
 * (prime_parametres). Un mois figé garde ses barèmes, verrouille ses fichiers
 * sources et réaffiche les résultats déjà consultés à l'identique.
 */
declare(strict_types=1);

const PAGES_PRIME = ['prime' => 'Prime Conducteur', 'chef' => "Chef d'équipe", 'zone' => 'Responsable de zone'];
const CHAMPS_BAREME = ['min', 'max', 'ponderation', 'bonus_max', 'valeur'];

const DROITS = [
    'parametres:prime' => 'Modifier les barèmes — Prime Conducteur',
    'figer:prime' => 'Figer / défiger le mois — Prime Conducteur',
    'parametres:chef' => "Modifier les barèmes — Chef d'équipe",
    'figer:chef' => "Figer / défiger le mois — Chef d'équipe",
    'parametres:zone' => 'Modifier les barèmes — Responsable de zone',
    'figer:zone' => 'Figer / défiger le mois — Responsable de zone',
];

const RANG1_KPI = [
    'PLP' => ['A' => [97, 99], 'B' => [97, 99], 'C' => [97, 99]],
    'Hotline' => ['A' => [93, 95], 'B' => [88, 95], 'C' => [93, 95]],
    'Construction' => ['A' => [88, 90], 'B' => [87, 90], 'C' => [87, 90]],
];

/** Prime Conducteur : clé, libellé, MIN, MAX, bonus max, pondération, unité, groupe. */
const PRIME_LIGNES = [
    ['gem', 'Taux transformation GEM', 80, 90, 5, 5, 'pct', 'RACC'],
    ['satcli_ok', 'Satcli (sur RDV OK)', 87, 95, 5, 5, 'pct', 'RACC'],
    ['satcli_nok', 'Satcli (sur RDV NOK)', 30, 45, 5, 5, 'pct', 'RACC'],
    ['absence', "Taux d'absence technicien", 1, 0, 5, 7.5, 'pct', 'RACC'],
    ['samedi_racc', 'Performance global Racc samedi', 85, 95, 5, 5, 'pct', 'RACC'],
    ['cr_ok', 'Taux de CR OK', 83, 90, 10, 10, 'pct', 'SAV'],
    ['secu_rdv', 'Sécurisation de RDV', 1, 0, 5, 5, 'pct', 'SAV'],
    ['clients', 'Clients très insatisfaits', 10, 4, 5, 5, 'pct', 'SAV'],
    ['delai_reception', 'Délais réception CR en jour', 2, 0, 5, 2.5, 'jours', 'SAV'],
    ['audit', 'Délai de traitement Audit PM', 3, 1, 5, 2.5, 'jours', 'SAV'],
    ['ree', 'Délai traitement remis en état', 9, 3, 5, 2.5, 'jours', 'SAV'],
    ['samedi_sav', 'Performance global SAV samedi', 87, 90, 5, 2.5, 'pct', 'SAV'],
    ['malfacons', 'MALFACONS', 500, 0, 5, 5, 'montant', 'Pénalités'],
    ['audits', 'AUDITS', 200, 0, 2.5, 2.5, 'montant', 'Pénalités'],
    ['check', 'Check-voisinage', 200, 0, 2.5, 5, 'montant', 'Pénalités'],
    ['coupure', 'Taux de coupure', 100, 0, 2.5, 2.5, 'montant', 'Pénalités'],
    ['fraude', 'Fraude PTO', 5, 1, 2.5, 5, 'pct', 'Pénalités'],
];

/** Responsable de zone : clé, libellé, groupe, unité, MIN, MAX, pondération. */
const ZONE_LIGNES = [
    ['perf_global', 'Performance global', 'RACC', 'pct', 83, 88, 15],
    ['brassage', 'Performance Brassage PM', 'RACC', 'pct', 70, 75, 2.5],
    ['migration', 'Sécurisation — Migration', 'RACC', 'pct', 70, 80, 10],
    ['p1', 'Sécurisation — P1', 'RACC', 'pct', 70, 80, 5],
    ['p2', 'Sécurisation — P2', 'RACC', 'pct', 80, 86, 5],
    ['delai_rdv_inst', "Délai de prise RDV d'installation", 'RACC', 'pct', 91, 95, 5],
    ['satcli_ok', 'Satcli (sur RDV OK)', 'RACC', 'pct', 87, 93, 5],
    ['satcli_nok', 'Satcli (sur RDV NOK)', 'RACC', 'pct', 30, 45, 5],
    ['gem', 'transformation des GEM', 'RACC', 'pct', 73, 79, 5],
    ['declenche', 'Taux déclenché', 'RACC', 'pct', 9, 7, 5],
    ['cr_ok', 'Taux de CR OK', 'SAV', 'pct', 81, 87, 10],
    ['delai_rdv_sav', 'Délai de prise RDV SAV', 'SAV', 'pct', 91, 95, 5],
    ['clients', 'CLIENTS TRES INSATISFAIT', 'SAV', 'pct', 10, 4, 5],
    ['audit', 'Délai de traitement Audit PM', 'SAV', 'jours', 3, 1, 2.5],
    ['ree', 'Délai traitement remis en état', 'SAV', 'jours', 9, 3, 2.5],
    ['malfacons', 'MALFACONS', 'Pénalités', 'montant', 1000, 0, 5],
    ['audits', 'AUDITS', 'Pénalités', 'montant', 500, 0, 0],
    ['check', 'Check-voisinage', 'Pénalités', 'montant', 2000, 0, 5],
    ['coupure', 'Taux de coupure', 'Pénalités', 'montant', 1000, 0, 0],
    ['fraude', 'Fraude PTO', 'Pénalités', 'pct', 5, 2, 2.5],
];

/** Chef d'équipe : début du motif KO dans le fichier, MIN, MAX, pondération. */
const CHEF_MOTIFS_RACC = [
    1 => ['CR DELAI - Code de reserve 1', 3.0, 0.0, 10.0],
    ['CR NOK cause OI - Absence de con', 4.0, 2.0, 2.5],
    ['CR NOK cause OI - pb sature', 3.0, 0.0, 2.5],
    ['CR DELAI - Organisation installateur', 1.0, 0.0, 2.5],
    ['CR NOK - Refus travaux client', 1.0, 0.0, 10.0],
    ['CR DELAI - Probleme signal PM', 1.0, 0.0, 2.5],
    ['CR DELAI - Probleme acces PM', 1.0, 0.0, 0.0],
    ['CR NOK cause OI - Route optique', 1.0, 0.0, 0.0],
    ['CR NOK cause OI - pbo absent', 0.5, 0.0, 2.5],
    ['CR DELAI - Besoin de nacelle', 0.5, 0.0, 0.0],
    ['CR NOK cause OI - Acces PB ou ch', 0.5, 0.0, 0.0],
    ['CR DELAI - Probleme dacces PM', 0.5, 0.0, 0.0],
];
const CHEF_RANG2 = ['A' => [80, 85], 'B' => [70, 75], 'C' => [70, 75]];
/** clé, libellé, MIN, MAX, pondération, unité */
const CHEF_SAV = [
    ['taux_cr_ok', 'Taux de CR OK', 83.0, 90.0, 2.5, 'pct'],
    ['delai_audit_pm', 'Délai de traitement Audit PM', 3.0, 1.0, 5.0, 'jours'],
    ['delai_ree', 'DELAI traitement remis en etat', 9.0, 3.0, 5.0, 'jours'],
];
/** code de clôture, MIN, MAX, pondération */
const CHEF_MOTIFS_SAV = [
    1 => ['SNR3j', 3.0, 2.0, 10.0],   // Déclenchement OI - lien PM-PBO HS
    ['INR1e', 0.5, 0.0, 2.5],         // Problème d'accès PBO
    ['INR2b', 0.5, 0.0, 10.0],        // Technicien absent au rendez-vous
    ['INR1f', 0.5, 0.0, 2.5],         // Problème d'accès PM
];
/** type dans le fichier, libellé, MIN, MAX, pondération */
const CHEF_PENALITES = [
    ['MalfaconsOI', 'MALFACONS', 100.0, 0.0, 10.0],
    ['Auditstech', 'AUDITS', 100.0, 0.0, 5.0],
    ['Checkvoisinage', 'Check-voisinage', 200.0, 0.0, 5.0],
    ['Tauxcoupures', 'Taux de coupure', 100.0, 0.0, 5.0],
];

function bareme(string $cle, string $label, string $groupe, string $unite, array $valeurs): array
{
    return ['cle' => $cle, 'label' => $label, 'groupe' => $groupe, 'unite' => $unite] + $valeurs;
}

function mmp($min, $max, $ponderation): array
{
    return ['min' => $min, 'max' => $max, 'ponderation' => $ponderation];
}

/** Tous les barèmes d'une page, avec leurs valeurs par défaut. */
function catalogue(string $page): array
{
    static $cache = [];
    if (isset($cache[$page])) {
        return $cache[$page];
    }
    $r = [bareme('plafond', 'Plafond prime', 'Général', 'montant',
        ['valeur' => ['prime' => 600, 'chef' => 450.0, 'zone' => 700][$page]])];
    if ($page === 'zone') {
        foreach (ZONE_LIGNES as [$cle, $label, $groupe, $unite, $mn, $mx, $p]) {
            $r[] = bareme($cle, $label, $groupe, $unite, mmp($mn, $mx, $p));
        }
        return $cache[$page] = $r;
    }
    foreach (RANG1_KPI as $b => $groupes) {
        foreach ($groupes as $g => [$mn, $mx]) {
            $r[] = bareme("r1.$b.$g", "Rang 1 — Barème $b — Groupe $g", 'RACC', 'pct', ['min' => $mn, 'max' => $mx]);
        }
    }
    if ($page === 'prime') {
        $r[] = bareme('r1.bloc', 'Rang 1 — bloc', 'RACC', 'pct', ['bonus_max' => 10, 'ponderation' => 12.5]);
        foreach ([['migration', 'Migration', 70, 80], ['p1', 'P1', 70, 80], ['p2', 'P2', 85, 90],
            ['rang4', 'Rang 4 et +', 75, 85]] as [$cle, $label, $mn, $mx]) {
            $r[] = bareme("secu.$cle", "Sécurisation — $label", 'RACC', 'pct', ['min' => $mn, 'max' => $mx]);
        }
        $r[] = bareme('secu.bloc', 'Sécurisation — bloc', 'RACC', 'pct', ['bonus_max' => 10, 'ponderation' => 10]);
        foreach (PRIME_LIGNES as [$cle, $label, $mn, $mx, $bm, $p, $unite, $groupe]) {
            $r[] = bareme($cle, $label, $groupe, $unite, mmp($mn, $mx, $p) + ['bonus_max' => $bm]);
        }
        return $cache[$page] = $r;
    }
    $r[] = bareme('r1.bloc', 'Rang 1 — bloc', 'RACC', 'pct', ['ponderation' => 2.5]);
    foreach (CHEF_RANG2 as $g => [$mn, $mx]) {
        $r[] = bareme("r2.$g", "Rang 2 et + — Groupe $g", 'RACC', 'pct', ['min' => $mn, 'max' => $mx]);
    }
    $r[] = bareme('r2.bloc', 'Rang 2 et + — bloc', 'RACC', 'pct', ['ponderation' => 2.5]);
    foreach (CHEF_MOTIFS_RACC as $i => [$motif, $mn, $mx, $p]) {
        $r[] = bareme("motif_racc.$i", $motif, 'Motifs KO RACC', 'pct', mmp($mn, $mx, $p));
    }
    foreach (CHEF_SAV as [$cle, $label, $mn, $mx, $p, $unite]) {
        $r[] = bareme("sav.$cle", $label, 'SAV', $unite, mmp($mn, $mx, $p));
    }
    foreach (CHEF_MOTIFS_SAV as $i => [$code, $mn, $mx, $p]) {
        $r[] = bareme("motif_sav.$i", codes_cloture()[strtoupper($code)]['libelle'] ?? $code,
            'Motifs SAV', 'pct', mmp($mn, $mx, $p));
    }
    foreach (CHEF_PENALITES as [$type, $label, $mn, $mx, $p]) {
        $r[] = bareme("pen.$type", $label, 'Pénalités', 'montant', mmp($mn, $mx, $p));
    }
    return $cache[$page] = $r;
}

function valeurs_bareme(array $item): array
{
    return array_intersect_key($item, array_flip(CHAMPS_BAREME));
}

/** Barèmes par défaut + modifications enregistrées (sans tenir compte du figement). */
function baremes_courants(string $page): array
{
    $modifs = [];
    foreach (lignes('SELECT cle, valeurs FROM prime_parametres WHERE page = ?', [$page]) as $l) {
        $modifs[$l['cle']] = lire_json($l['valeurs']) ?: [];
    }
    $r = [];
    foreach (catalogue($page) as $item) {
        $v = valeurs_bareme($item);
        $r[$item['cle']] = array_merge($v, array_intersect_key($modifs[$item['cle']] ?? [], $v));
    }
    return $r;
}

/** Barèmes à appliquer : ceux du figement si le mois est figé, sinon les courants. */
function baremes_effectifs(string $page, ?string $mois): array
{
    $fige = mois_fige($page, $mois);
    return $fige ? lire_json($fige['parametres']) : baremes_courants($page);
}

function total_ponderations(array $valeurs): float
{
    $t = 0.0;
    foreach ($valeurs as $v) {
        $t += $v['ponderation'] ?? 0;
    }
    return arrondi($t, 4);
}

/** Applique des modifications après contrôle et garde l'historique. */
function modifier_baremes(string $page, array $changements, int $userId): void
{
    $cat = array_column(catalogue($page), null, 'cle');
    $courant = baremes_courants($page);
    $nouveau = $courant;
    foreach ($changements as $cle => $champs) {
        if (!isset($cat[$cle])) {
            throw new ErreurMetier("Paramètre inconnu : $cle");
        }
        $label = $cat[$cle]['label'];
        foreach ($champs as $champ => $valeur) {
            if (!array_key_exists($champ, $nouveau[$cle])) {
                throw new ErreurMetier("« $champ » n'est pas modifiable pour $label.");
            }
            $valeur = decimal($valeur);
            if ($valeur === null) {
                throw new ErreurMetier("Valeur non numérique pour $label ($champ).");
            }
            if ($valeur < 0 || (in_array($champ, ['ponderation', 'bonus_max'], true) && $valeur > 100)) {
                throw new ErreurMetier("Valeur hors limites pour $label ($champ).");
            }
            $nouveau[$cle][$champ] = $valeur;
        }
    }
    foreach ($nouveau as $cle => $v) {
        if (isset($v['min']) && $v['min'] == $v['max']) {
            throw new ErreurMetier("KPI MIN et KPI MAX identiques pour {$cat[$cle]['label']}.");
        }
    }
    $total = total_ponderations($nouveau);
    if (abs($total - 100) > 0.001) {
        throw new ErreurMetier('La somme des pondérations doit faire 100 % (actuellement ' . (string) $total . ' %).');
    }
    transaction(function () use ($page, $changements, $cat, $courant, $nouveau, $userId) {
        foreach (array_keys($changements) as $cle) {
            if ($nouveau[$cle] == $courant[$cle]) {
                continue;
            }
            inserer('prime_parametres_historique', ['page' => $page, 'cle' => $cle, 'avant' => json($courant[$cle]),
                'apres' => json($nouveau[$cle]), 'user_id' => $userId, 'at' => maintenant()]);
            // Retour à la valeur d'origine : plus rien à garder en base.
            requete('DELETE FROM prime_parametres WHERE page = ? AND cle = ?', [$page, $cle]);
            if ($nouveau[$cle] != valeurs_bareme($cat[$cle])) {
                inserer('prime_parametres', ['page' => $page, 'cle' => $cle, 'valeurs' => json($nouveau[$cle]),
                    'updated_by' => $userId, 'updated_at' => maintenant()]);
            }
        }
    });
}

// --------------------------------------------------------------------------
// Figement mensuel
// --------------------------------------------------------------------------
function mois_fige(string $page, ?string $mois): ?array
{
    return $mois === null ? null
        : ligne('SELECT * FROM mois_figes WHERE page = ? AND period = ? AND actif = 1 LIMIT 1', [$page, $mois]);
}

function figer_mois(string $page, string $mois, ?int $userId, ?string $motif): void
{
    inserer('mois_figes', ['page' => $page, 'period' => $mois, 'parametres' => json(baremes_courants($page)),
        'actif' => 1, 'fige_par' => $userId, 'fige_le' => maintenant(), 'motif' => $motif]);
}

/** Clé d'une sélection (départements, samedis) : « tous » ou « 13,84 ». */
function cle_selection(array $selection): string
{
    $s = array_map('strval', $selection);
    sort($s, SORT_STRING);
    return $s ? implode(',', $s) : 'tous';
}

/** Résultat conservé d'un mois figé pour cette sélection, ou null. */
function resultat_fige(array $fige, array $selection): ?array
{
    return lire_json(valeur('SELECT data FROM resultats_figes WHERE mois_fige_id = ? AND selection = ? LIMIT 1',
        [(int) $fige['id'], cle_selection($selection)]));
}

function conserver_resultat(array $fige, array $selection, array $data): void
{
    requete('INSERT IGNORE INTO resultats_figes (mois_fige_id, selection, data, created_at) VALUES (?, ?, ?, ?)',
        [(int) $fige['id'], cle_selection($selection), json($data), maintenant()]);
}

function info_figement(?array $fige, array $noms = []): ?array
{
    return $fige === null ? null : ['id' => (int) $fige['id'], 'period' => $fige['period'],
        'fige_le' => iso_minutes($fige['fige_le']), 'fige_par' => $noms[$fige['fige_par']] ?? null,
        'motif' => $fige['motif']];
}

/** Sources (fichiers) utilisées par une page. */
function sources_de_page(string $page): array
{
    if ($page === 'prime') {
        return array_merge(sources_calculees(), ['penalites', 'fraude_pto', 'absence_technicien']);
    }
    return array_column($page === 'chef' ? CHEF_SOURCES : ZONE_SOURCES, 0);
}

/** Raisons de refuser le réimport d'une source sur des mois figés. @return string[] */
function mois_verrouilles(string $source, array $mois): array
{
    $r = [];
    foreach (lignes('SELECT page, period FROM mois_figes WHERE actif = 1 AND period IN (' . marqueurs(count($mois))
        . ')', $mois) as $f) {
        if (isset(PAGES_PRIME[$f['page']]) && in_array($source, sources_de_page($f['page']), true)) {
            $r[] = "{$f['period']} est figé pour la page " . PAGES_PRIME[$f['page']];
        }
    }
    return $r;
}

// --------------------------------------------------------------------------
// Gel automatique : le 10 du mois (heure de Paris), le mois précédent est figé.
// Jamais un samedi ; rattrapage jusqu'à la fin du mois ; un mois déjà figé ou
// défigé volontairement n'est jamais refigé.
// --------------------------------------------------------------------------
function jour_de_gel(): int
{
    return min(max(env_int('AUTO_FREEZE_DAY', 10), 1), 28);
}

/** Mois à figer à cette date (« AAAA-MM-JJ »), ou null. */
function mois_a_figer(string $jour): ?string
{
    if (est_samedi($jour) || (int) substr($jour, 8, 2) < jour_de_gel()) {
        return null;
    }
    return gmdate('Y-m', gmmktime(12, 0, 0, (int) substr($jour, 5, 2), 0, (int) substr($jour, 0, 4)));
}

/** @return string[] pages figées */
function gel_automatique(?string $jour = null): array
{
    if (in_array(trim(env('AUTO_FREEZE_ENABLED', '1')), ['0', 'false', 'False', 'non', ''], true)) {
        return [];
    }
    if ($jour === null) {
        try {
            $zone = new DateTimeZone(env('AUTO_FREEZE_TZ', 'Europe/Paris'));
        } catch (Exception $e) {
            $zone = new DateTimeZone('UTC');
        }
        $jour = (new DateTime('now', $zone))->format('Y-m-d');
    }
    $mois = mois_a_figer($jour);
    if ($mois === null || (int) valeur("SELECT COUNT(DISTINCT page) FROM mois_figes WHERE period = ?
            AND page IN ('prime', 'chef', 'zone')", [$mois]) === 3) {
        return [];
    }
    // Verrou : deux connexions simultanées ne doivent pas figer deux fois.
    if ((int) valeur("SELECT GET_LOCK('mig_gel_auto', 0)") !== 1) {
        return [];
    }
    $faits = [];
    try {
        foreach (array_keys(PAGES_PRIME) as $page) {
            if (valeur('SELECT id FROM mois_figes WHERE page = ? AND period = ? LIMIT 1', [$page, $mois]) === null) {
                figer_mois($page, $mois, null, 'Gel automatique mensuel (le ' . jour_de_gel() . ' du mois, mois précédent)');
                $faits[] = $page;
            }
        }
    } finally {
        valeur("SELECT RELEASE_LOCK('mig_gel_auto')");
    }
    return $faits;
}
