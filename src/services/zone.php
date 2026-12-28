<?php
/**
 * Prime Responsable de zone. Les indicateurs communs viennent de la Prime
 * Conducteur ; ceux propres à la page :
 *   Performance global        = CR_MNT_OK / RDV (Taux RACC Graphe)
 *   Performance Brassage PM   = idem, lignes « Type Prestation » = PLP_BRASSAGE
 *   Délai de prise RDV inst.  = « Delais 1er rdv inf 20j » = 1 / toutes les lignes
 *   Transformation des GEM    = Σ TERMINEE_OK / Σ Total
 *   Taux déclenché            = Σ True / Σ Nombre
 *   Délai de prise RDV SAV    = Q25.1 = 1 / toutes les lignes
 */
declare(strict_types=1);

/** Colonne dont le nom est exactement celui-ci, aux accents et espaces près. */
function colonne_nommee(Jeu $j, string $nom): ?string
{
    return $j->chercher(function ($c) use ($nom) {
        return normaliser_motif($c) === normaliser_motif($nom);
    });
}

/** Résultat d'un indicateur : [numérateur, dénominateur, erreur]. */
function erreur_zone(string $message): array
{
    return [null, null, $message];
}

function zone_performance(?Jeu $j, ?array $depts, bool $brassage): array
{
    if ($j === null || $j->vide()) {
        return erreur_zone('Taux RACC Graphe absent pour ce mois.');
    }
    $j = filtrer_departements($j, $depts, ...DEPT_TOUS);
    if (!$j->a('GRP_STATUT_CRINSTALL_MNT')) {
        return erreur_zone('Colonne GRP_STATUT_CRINSTALL_MNT introuvable. ' . liste_colonnes($j));
    }
    $type = $brassage ? (colonne_nommee($j, 'Type Prestation') ?? colonne_contenant($j, 'type', 'prestation')) : null;
    if ($brassage && $type === null) {
        return erreur_zone('Colonne « Type Prestation » introuvable. ' . liste_colonnes($j));
    }
    $n = $ok = 0;
    foreach ($j->lignes as $l) {
        if (!$brassage || strtoupper(trim(texte($l[$type] ?? null))) === 'PLP_BRASSAGE') {
            $n++;
            $ok += ($l['GRP_STATUT_CRINSTALL_MNT'] ?? null) === 'CR_MNT_OK' ? 1 : 0;
        }
    }
    return [$ok, $n, null];
}

/** Valeurs égales à 1 / toutes les lignes, vides comprises. */
function zone_valeurs_a_1(Jeu $j, string $colonne): array
{
    $n = 0;
    foreach ($j->lignes as $l) {
        $n += decimal($l[$colonne] ?? null) === 1.0 ? 1 : 0;
    }
    return [$n, count($j->lignes), null];
}

function zone_delai_installation(?Jeu $j, ?array $depts): array
{
    if ($j === null || $j->vide()) {
        return erreur_zone('Fichier « TCD Délais du 1er RDV » absent pour ce mois.');
    }
    $j = filtrer_departements($j, $depts, ...DEPT_TOUS);
    $c = colonne_nommee($j, 'Delais 1er rdv inf 20j');
    return $c === null ? erreur_zone('Colonne « Delais 1er rdv inf 20j » introuvable. ' . liste_colonnes($j))
        : zone_valeurs_a_1($j, $c);
}

function zone_delai_sav(?Jeu $j, ?array $depts): array
{
    if ($j === null || $j->vide()) {
        return erreur_zone('Comparaison Mainteneurs FTTH absent pour ce mois.');
    }
    $j = filtrer_departements($j, $depts, ...DEPT_TOUS);
    $c = $j->chercher(function ($c) {
        return strpos(strtolower($c), 'q25.1') !== false;
    });
    return $c === null
        ? erreur_zone("Colonne « Q25.1-% d'inter dans les délais de pris de RDV » introuvable. " . liste_colonnes($j))
        : zone_valeurs_a_1($j, $c);
}

function zone_sommes(Jeu $j, string $num, string $den): array
{
    $n = $d = 0.0;
    foreach ($j->lignes as $l) {
        $n += decimal($l[$num] ?? null) ?? 0;
        $d += decimal($l[$den] ?? null) ?? 0;
    }
    return [(int) $n, (int) $d, null];
}

function zone_gem(?Jeu $j, ?array $depts): array
{
    if ($j === null || $j->vide()) {
        return erreur_zone('Fichier de transformation GEM absent pour ce mois.');
    }
    $j = sans_totaux(filtrer_departements($j, $depts, ...DEPT_TOUS));
    $ok = colonne_nommee($j, 'TERMINEE_OK');
    $total = colonne_nommee($j, 'Total');
    return $ok === null || $total === null
        ? erreur_zone('Colonnes TERMINEE_OK et Total requises (le taux se calcule sur le total des lignes). ' . liste_colonnes($j))
        : zone_sommes($j, $ok, $total);
}

function zone_declenche(?Jeu $j, ?array $depts): array
{
    if ($j === null || $j->vide()) {
        return erreur_zone('Fichier « Taux déclenché » absent pour ce mois.');
    }
    $j = sans_totaux(filtrer_departements($j, $depts, ...DEPT_TOUS));
    $vrai = $j->chercher(function ($c) {
        return in_array(strtolower(trim($c)), ['true', 'vrai'], true);
    });
    $nombre = colonne_nommee($j, 'Nombre');
    return $vrai === null || $nombre === null
        ? erreur_zone('Colonnes « True » et « Nombre » requises. ' . liste_colonnes($j)) : zone_sommes($j, $vrai, $nombre);
}

function calculer_zone(array $s, array $jeux, ?array $depts, array $p): array
{
    $plafond = $p['plafond']['valeur'];
    $rows = [];
    $ajouter = function (string $section, string $label, string $cle, ?float $valeur, string $source, ?string $erreur,
        array $extra = []) use (&$rows, $p, $plafond) {
        $k = $p[$cle];
        $bonus = bonus_atteint($valeur, $k['min'], $k['max']);
        $exact = $plafond * $k['ponderation'] / 100 * ($bonus ?? 0.0);
        $rows[$section][] = ['exact' => $exact, 'ligne' => $extra + [
            'label' => $label, 'sous_libelle' => null, 'resultat' => arrondi_ou_null($valeur), 'unite' => 'pct',
            'kpi_min' => $k['min'], 'kpi_max' => $k['max'], 'ponderation' => $k['ponderation'],
            'bonus' => $bonus === null ? null : arrondi($bonus * 100), 'montant' => arrondi($exact), 'source' => $source,
            'reutilise_conducteur' => false, 'numerateur' => null, 'denominateur' => null, 'erreur' => $erreur]];
    };
    $calcul = function (string $section, string $label, string $cle, array $r, string $source) use ($ajouter) {
        [$num, $den, $erreur] = $r;
        $ajouter($section, $label, $cle, $den ? pct_exact($num, $den) : null, $source, $erreur,
            ['numerateur' => $num, 'denominateur' => $den]);
    };
    $reprise = function (string $section, string $label, string $cle, ?array $c, string $source, ?string $sous = null) use ($ajouter) {
        $num = $c['nombre_ok'] ?? $c['nb_notation'] ?? $c['nombre'] ?? null;
        $den = isset($c['nombre_ok']) ? $c['nombre'] : ($c['total'] ?? null);
        $ajouter($section, $label, $cle, $den ? pct_exact($num ?? 0, $den) : ($c['taux'] ?? null), $source,
            $c ? null : 'Indicateur non disponible dans la Prime Conducteur pour ce mois.',
            ['sous_libelle' => $sous, 'reutilise_conducteur' => true, 'numerateur' => $num, 'denominateur' => $den]);
    };
    $delai = function (string $label, string $cle, ?array $c, string $source) use ($ajouter) {
        $ajouter('sav', $label, $cle, $c['p90_jours_brut'] ?? null, $source, $c ? null : 'Indicateur non disponible pour ce mois.',
            ['unite' => 'jours', 'reutilise_conducteur' => true]);
    };

    $graphe = $jeux['taux_racc_graphe'] ?? null;
    $p1p2 = $s['indicateur_delai_1er_rdv'] ?? [];
    $sav = $s['indicateur_sav'] ?? [];
    $calcul('racc', 'Performance global', 'perf_global', zone_performance($graphe, $depts, false), 'Taux RACC Graphe');
    $calcul('racc', 'Performance Brassage PM', 'brassage', zone_performance($graphe, $depts, true),
        'Taux RACC Graphe · Type Prestation = PLP_BRASSAGE');
    $reprise('racc', 'Migration', 'migration', $s['indicateur_racc_global']['migration'] ?? null,
        'Taux RACC Graphe (Conducteur)', 'Sécurisation');
    $reprise('racc', 'P1', 'p1', $p1p2['p1'] ?? null, 'Fichier P1 / P2 (Conducteur)', 'Sécurisation');
    $reprise('racc', 'P2', 'p2', $p1p2['p2'] ?? null, 'Fichier P1 / P2 (Conducteur)', 'Sécurisation');
    $calcul('racc', 'Délai de prise RDV d’installation', 'delai_rdv_inst',
        zone_delai_installation($jeux['delais_1er_rdv_tcd'] ?? null, $depts), 'TCD Délais du 1er RDV · Delais 1er rdv inf 20j');
    $reprise('racc', 'Satcli ( sur RDV OK)', 'satcli_ok', $s['indicateur_satcli_ok']['satcli_ok'] ?? null,
        'Taux de 5 RACC OK (Conducteur)');
    $reprise('racc', 'Satcli ( sur RDV NOK)', 'satcli_nok', $s['indicateur_satcli_nok']['satcli_nok'] ?? null,
        'Taux de 5 RACC NOK (Conducteur)');
    $calcul('racc', 'transformation des GEM', 'gem', zone_gem($jeux['prime_gem_nok'] ?? null, $depts),
        'Prime — GEM NOK · Σ TERMINEE_OK / Σ Total');
    $calcul('racc', 'Taux déclenché', 'declenche', zone_declenche($jeux['taux_declenche'] ?? null, $depts),
        'Taux déclenché · Σ True / Σ Nombre');

    $reprise('sav', 'Taux de CR OK', 'cr_ok', $sav['q25_2'] ?? null, 'Comparaison Mainteneurs (Conducteur)');
    $calcul('sav', 'Délai de prise RDV SAV', 'delai_rdv_sav',
        zone_delai_sav($jeux['comparaison_mainteneurs_ftth'] ?? null, $depts),
        'Comparaison Mainteneurs · Q25.1 = 1 / toutes les lignes');
    $reprise('sav', 'CLIENTS TRES INSATISFAIT', 'clients', $sav['q25_3'] ?? null,
        'Comparaison Mainteneurs · Q25.3 = 1 / valeurs renseignées (Conducteur)');
    $delai('Délai de traitement Audit PM', 'audit', $s['indicateur_report_rdv']['delai_audit_pm'] ?? null,
        'Audit FTTH · P90 (Conducteur)');
    $delai('Délai traitement remis en etat', 'ree', $s['indicateur_delai_ree']['delai_ree'] ?? null,
        'REE · CENTILE(« délai jour décimal » ;0,9) (Conducteur)');

    foreach ([['MALFACONS', 'malfacons', 'malfacons'], ['AUDITS', 'audits', 'audits'],
        ['Check-voisinage', 'check_voisinage', 'check'], ['Taux de coupure', 'taux_coupure', 'coupure']] as [$label, $type, $cle]) {
        $c = $s['penalites'][$type] ?? null;
        $ajouter('penalites', $label, $cle, $c['montant'] ?? null, 'Pénalités · total MONTANT (Conducteur)',
            $c ? null : 'Fichier Pénalités absent pour ce mois.', ['unite' => 'montant', 'reutilise_conducteur' => true]);
    }
    // Fraude PTO : reprise du Conducteur, sinon même calcul (mois sans autre fichier).
    $f = $s['fraude_pto'] ?? null;
    $reprisFraude = $f !== null;
    $erreur = null;
    if (!$reprisFraude) {
        $j = $jeux['fraude_pto'] ?? null;
        if ($j === null || $j->vide()) {
            $erreur = 'Fichier « Fraude PTO » absent pour ce mois.';
        } else {
            try {
                $f = analyser_fraude($j, $depts);
            } catch (ErreurMetier $e) {
                $erreur = $e->getMessage();
            }
        }
    }
    $ajouter('penalites', 'Fraude PTO', 'fraude', $f ? pct_exact($f['nombre'], $f['total']) : null,
        'Fraude PTO · valeurs à 1 / valeurs renseignées' . ($reprisFraude ? ' (Conducteur)' : ''), $erreur,
        ['reutilise_conducteur' => $reprisFraude, 'numerateur' => $f['nombre'] ?? null, 'denominateur' => $f['total'] ?? null]);
    $alertes = empty($f['valeurs_inattendues']) ? [] : ["Fraude PTO : {$f['valeurs_inattendues']} valeur(s) ni 0 ni 1, "
        . 'gardées au dénominateur mais jamais comptées comme fraude.'];

    $sections = [];
    foreach (['racc' => ['RACC', 'Somme RACC'], 'sav' => ['SAV', 'Somme SAV'],
        'penalites' => ['Pénalités', 'Somme Pénalités']] as $cle => [$titre, $label]) {
        $sections[] = ['key' => $cle, 'title' => $titre, 'somme_label' => $label, 'rows' => array_column($rows[$cle], 'ligne'),
            'ponderation' => somme(array_column($rows[$cle], 'ligne'), 'ponderation'), 'montant' => somme($rows[$cle], 'exact')];
    }
    $total = somme($sections, 'montant');
    return ['plafond' => $plafond, 'sections' => $sections, 'warnings' => $alertes,
        'total' => ['ponderation' => somme($sections, 'ponderation'), 'montant' => $total, 'prime' => min($total, $plafond)]];
}

function zone_du_compte(array $u, array $depts, ?string $mois): array
{
    $x = preparer_page($u, 'zone', sources_de_categorie('zouhir', 'prime_extra', 'chef'), $depts, $mois);
    if ($x['conserve'] !== null) {
        return $x['conserve'];
    }
    $mois = $x['mois'];
    foreach (['delais_1er_rdv_tcd', 'fraude_pto', 'taux_declenche'] as $slot) {
        if (!isset($x['jeux'][$slot]) && source_presente($slot, $mois)) {
            $x['jeux'][$slot] = charger_jeu($slot, $mois);
        }
    }
    $data = calculer_zone($x['conducteur']['sections'] ?? [], $x['jeux'], $x['depts'], baremes_effectifs('zone', $mois));
    $erreurs = [];
    foreach ($data['sections'] as $s) {
        foreach ($s['rows'] as $r) {
            // Une source présente mais vide pour le périmètre n'est pas une erreur de fichier.
            if ($r['erreur'] !== null && !preg_match('/absent|non disponible/i', $r['erreur'])) {
                $erreurs[$r['label']] = $r['erreur'];
            }
        }
    }
    $chargees = array_keys($x['jeux']);
    sort($chargees);
    $data['sources'] = etat_fichiers_page(ZONE_SOURCES, $mois, $erreurs);
    $data['meta'] = ['period' => $mois, 'periods_disponibles' => $x['mois_dispo'], 'departements' => $x['depts'],
        'departements_disponibles' => departements_proposes($x, $x['jeux']['fraude_pto'] ?? null, 'CODE_DEPARTEMENT'),
        'perimetre' => $x['perimetre'], 'conducteur_erreur' => $x['erreur'], 'sources_chargees' => $chargees,
        'fige' => info_figement($x['fige'])];
    if ($x['fige']) {
        conserver_resultat($x['fige'], $x['depts'] ?? [], $data);
    }
    return $data;
}
