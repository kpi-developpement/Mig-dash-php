<?php
/**
 * API de lecture des Données Zouheir pour d'autres outils (Power BI, Excel…).
 * Sans connexion, mais seulement pour les sources et colonnes qu'un
 * administrateur a explicitement publiées.
 */
declare(strict_types=1);

/** Vérifie que la source peut être exposée ; retourne la source libre éventuelle. */
function source_exposable(string $slot): ?array
{
    if (a_pour_categorie($slot, 'archive', 'chef')) {
        throw new ErreurHttp(404, "Source non exposée par l'API.");
    }
    if (isset(SOURCES[$slot])) {
        return null;
    }
    $s = source_libre($slot);
    if ($s === null) {
        throw new ErreurHttp(404, 'Source inconnue. Consultez les 11 sources de Données Zouheir.');
    }
    return $s;
}

/** Colonnes réellement importées : 3 lignes par mois, sur les 120 derniers mois. */
function colonnes_disponibles(string $slot, ?array $libre): array
{
    if ($libre !== null) {
        return $libre['columns'];
    }
    $c = [];
    foreach (colonne('SELECT DISTINCT period FROM zouhir_data WHERE source_slot = ? ORDER BY period DESC LIMIT 120', [$slot]) as $mois) {
        foreach (colonne('SELECT row_data FROM zouhir_data WHERE source_slot = ? AND period <=> ? ORDER BY id DESC LIMIT 3',
            [$slot, $mois]) as $l) {
            $c += lire_json($l);
        }
    }
    $c = array_map('strval', array_keys($c));
    usort($c, function ($a, $b) {
        return strcmp(mb_strtolower($a), mb_strtolower($b));
    });
    return $c;
}

function mois_disponibles(string $slot, ?array $libre): array
{
    return $libre !== null ? mois_source_libre($libre) : colonne('SELECT DISTINCT period FROM zouhir_data
        WHERE source_slot = ? AND period IS NOT NULL ORDER BY period DESC', [$slot]);
}

function publication(string $slot): array
{
    $p = ligne('SELECT * FROM zouhir_public_sources WHERE source_slot = ?', [$slot]);
    $c = $p ? (lire_json($p['allowed_columns']) ?: []) : [];
    return ['enabled' => $p && $p['enabled'] && $c, 'columns' => $c];
}

function colonnes_publiees(string $slot): array
{
    $p = publication($slot);
    if (!$p['enabled']) {
        throw new ErreurHttp(403, "Cette source n'est pas publiée. Un administrateur doit d'abord choisir les colonnes partageables.");
    }
    return $p['columns'];
}

function fiche_api(string $slot, string $label, string $description, array $colonnes, array $mois): array
{
    $base = "/api/integrations/zouhir/$slot";
    return ['slot' => $slot, 'label' => $label, 'description' => $description, 'path' => $base,
        'schema_path' => "$base/schema", 'csv_path' => "$base/csv", 'columns' => $colonnes, 'periods' => $mois,
        'publication' => publication($slot)];
}

function page_publique(string $slot, int $tailleDefaut, int $tailleMax): array
{
    $libre = source_exposable($slot);
    $publiees = colonnes_publiees($slot);
    $mois = url_texte('period');
    if ($mois !== null && !est_mois($mois)) {
        throw new ErreurHttp(422, 'Format de mois attendu : AAAA-MM');
    }
    $dept = url_entier('departement', null, 1, 999);
    $page = url_entier('page', 1, 1, 1000000);
    $taille = url_entier('page_size', $tailleDefaut, 1, $tailleMax);
    $colonnes = $publiees;
    if (trim((string) url_texte('columns')) !== '') {
        $colonnes = array_map('trim', explode(',', url_texte('columns')));
        if (in_array('', $colonnes, true) || count($colonnes) !== count(array_unique($colonnes))) {
            throw new ErreurHttp(422, 'Liste de colonnes invalide ou dupliquée');
        }
        $interdites = array_diff($colonnes, $publiees);
        if ($interdites) {
            sort($interdites);
            throw new ErreurHttp(403, 'Colonnes non publiées : ' . implode(', ', $interdites));
        }
    }
    if ($libre !== null) {
        [$total, $rows] = lire_source_libre($libre, $mois, $dept, $page, $taille);
    } else {
        $where = 'source_slot = ?' . ($mois === null ? '' : ' AND period = ?') . ($dept === null ? '' : ' AND departement = ?');
        $params = array_values(array_filter([$slot, $mois, $dept], function ($v) {
            return $v !== null;
        }));
        $total = (int) valeur("SELECT COUNT(*) FROM zouhir_data WHERE $where", $params);
        $rows = array_map('lire_json', colonne("SELECT row_data FROM zouhir_data WHERE $where ORDER BY id LIMIT $taille OFFSET "
            . ($page - 1) * $taille, $params));
    }
    return ['source' => $slot, 'label' => $libre['label'] ?? SOURCES[$slot]['label'], 'period' => $mois, 'departement' => $dept,
        'columns' => $colonnes, 'page' => $page, 'page_size' => $taille, 'total' => $total,
        'has_more' => $page * $taille < $total,
        'rows' => array_map(function ($r) use ($colonnes) {
            $x = [];
            foreach ($colonnes as $c) {
                $x[$c] = $r[$c] ?? null;
            }
            return (object) $x;
        }, $rows)];
}

function ligne_csv_sure(array $valeurs): string
{
    return implode(',', array_map(function ($v) {
        $s = $v === null ? '' : texte($v);
        // Éviter les formules injectées lors d'une ouverture dans Excel.
        if (is_string($v) && preg_match('/^\s*[=+\-@]/', $s)) {
            $s = "'$s";
        }
        return preg_match('/[",\r\n]/', $s) ? '"' . str_replace('"', '""', $s) . '"' : $s;
    }, $valeurs)) . "\r\n";
}

return [
    ['GET', '/api/integrations/zouhir/catalog', function () {
        exiger_permission('manage_users');
        $r = [];
        foreach (SOURCES as $slot => $s) {
            if (!in_array($s['categorie'], ['archive', 'chef'], true)) {
                $r[] = fiche_api($slot, $s['label'], $s['description'], colonnes_disponibles($slot, null), mois_disponibles($slot, null));
            }
        }
        foreach (lister_sources_libres() as $s) {
            $r[] = fiche_api($s['slot'], $s['label'], $s['description'], $s['columns'], $s['periods']) + ['custom' => true];
        }
        return $r;
    }],

    ['GET', '/api/integrations/zouhir/publications/{slot}', function (string $slot) {
        exiger_permission('manage_users');
        $libre = source_exposable($slot);
        return ['slot' => $slot] + publication($slot) + ['available_columns' => colonnes_disponibles($slot, $libre)];
    }],

    ['PUT', '/api/integrations/zouhir/publications/{slot}', function (string $slot) {
        $u = exiger_permission('manage_users');
        $libre = source_exposable($slot);
        $colonnes = champ(corps_json(), 'columns', 'textes', []);
        if (!$colonnes || count($colonnes) > 150) {
            throw new ErreurHttp(422, 'Choisissez de 1 à 150 colonnes.');
        }
        if (count($colonnes) !== count(array_unique($colonnes))) {
            throw new ErreurHttp(422, 'Colonnes dupliquées');
        }
        $existantes = colonnes_disponibles($slot, $libre);
        if (!$existantes) {
            throw new ErreurHttp(422, 'Importez ce fichier avant de publier son API.');
        }
        $inconnues = array_diff($colonnes, $existantes);
        if ($inconnues) {
            sort($inconnues);
            throw new ErreurHttp(422, ['message' => 'Colonnes non présentes dans les fichiers importés', 'columns' => $inconnues]);
        }
        requete('INSERT INTO zouhir_public_sources (source_slot, enabled, allowed_columns, updated_by, updated_at)
            VALUES (?, 1, ?, ?, ?) ON DUPLICATE KEY UPDATE enabled = 1, allowed_columns = VALUES(allowed_columns),
            updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)', [$slot, json($colonnes), (int) $u['id'], maintenant()]);
        return ['slot' => $slot] + publication($slot);
    }],

    ['DELETE', '/api/integrations/zouhir/publications/{slot}', function (string $slot) {
        $u = exiger_permission('manage_users');
        source_exposable($slot);
        requete('UPDATE zouhir_public_sources SET enabled = 0, updated_by = ?, updated_at = ? WHERE source_slot = ?',
            [(int) $u['id'], maintenant(), $slot]);
        return ['slot' => $slot, 'enabled' => false, 'columns' => []];
    }],

    ['GET', '/api/integrations/zouhir/{slot}/schema', function (string $slot) {
        $libre = source_exposable($slot);
        return ['source' => $slot, 'label' => $libre['label'] ?? SOURCES[$slot]['label'], 'columns' => colonnes_publiees($slot),
            'periods' => mois_disponibles($slot, $libre), 'path' => "/api/integrations/zouhir/$slot"];
    }],

    ['GET', '/api/integrations/zouhir/{slot}/csv', function (string $slot) {
        $r = page_publique($slot, 1000, 10000);
        $csv = "\u{FEFF}" . ligne_csv_sure($r['columns']);
        foreach ($r['rows'] as $l) {
            $csv .= ligne_csv_sure(array_values((array) $l));
        }
        return new ReponseFichier($csv, 'text/csv; charset=utf-8', $slot . '-' . ($r['period'] ?? 'tous-mois') . "-page-{$r['page']}.csv",
            ['X-Total-Count' => (string) $r['total'], 'X-Has-More' => $r['has_more'] ? 'true' : 'false']);
    }],

    ['GET', '/api/integrations/zouhir/{slot}', function (string $slot) {
        return page_publique($slot, 100, 1000);
    }],
];
