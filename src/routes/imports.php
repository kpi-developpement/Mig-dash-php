<?php
/** Import des rapports Migration / P1 / BTE / WSF et fichiers libres. */
declare(strict_types=1);

return [
    ['GET', '/api/imports/history', function () {
        exiger_permission('view_reports');
        $r = [];
        foreach (lignes('SELECT * FROM import_log ORDER BY imported_at DESC, id DESC LIMIT '
            . url_entier('limit', 50, 1, 500)) as $l) {
            $r[] = ['id' => (int) $l['id'], 'report_type' => $l['report_type'], 'file_name' => $l['file_name'],
                'nb_rows_source' => (int) $l['nb_rows_source'], 'nb_rows_new' => (int) $l['nb_rows_new'],
                'nb_rows_updated' => (int) $l['nb_rows_updated'], 'imported_at' => iso($l['imported_at']), 'error' => $l['error']];
        }
        return $r;
    }],

    ['POST', '/api/imports/conducteur/{slot}', function () {
        exiger_permission('upload_reports');
        throw new ErreurHttp(410, "L'import côté Conducteur/Prime est désactivé. "
            . "Importez ce fichier depuis l'interface « Données Zouheir » ; "
            . 'la Prime sera recalculée automatiquement à partir de ces données.');
    }],

    ['POST', '/api/imports/{type}', function (string $type) {
        $u = exiger_permission('upload_reports');
        if (!isset(RAPPORTS[$type])) {
            throw new ErreurHttp(400, "Type inconnu : $type. Autorisés : " . implode(', ', array_keys(RAPPORTS)));
        }
        if (!in_array($type, modules_effectifs($u), true)) {
            throw new ErreurHttp(403, "Accès non autorisé : $type");
        }
        set_time_limit(0);
        [$chemin, $nom] = fichier_recu();
        return importer_rapport($type, $chemin, $nom, (int) $u['id']);
    }],

    // ----------------------------------------------------------------------
    // Fichiers libres
    // ----------------------------------------------------------------------
    ['GET', '/api/custom-sources', function () {
        exiger_module('zouhir');
        return lister_sources_libres();
    }],

    ['POST', '/api/custom-sources/import', function () {
        exiger_module('zouhir');
        $u = exiger_permission('manage_users');
        set_time_limit(0);
        [$chemin, $nom] = fichier_recu();
        $mois = ($_POST['period'] ?? '') ?: null;
        if ($mois !== null && !est_mois($mois)) {
            throw new ErreurHttp(422, 'Mois attendu au format AAAA-MM');
        }
        return cree(importer_source_libre($chemin, $nom, ($_POST['label'] ?? '') ?: null, $mois, (int) $u['id']));
    }],

    ['GET', '/api/custom-sources/{slot}', function (string $slot) {
        exiger_module('zouhir');
        $s = source_libre($slot);
        if ($s === null) {
            throw new ErreurHttp(404, 'Source personnalisée introuvable');
        }
        $page = url_entier('page', 1, 1, 1000000);
        $taille = url_entier('page_size', 50, 1, 500);
        [$total, $rows] = lire_source_libre($s, url_texte('period') ?: null, url_entier('departement'), $page, $taille);
        return ['slot' => $slot, 'columns' => $s['columns'], 'total' => $total, 'page' => $page, 'page_size' => $taille,
            'periods' => mois_source_libre($s), 'rows' => array_map(function ($r) {
                return (object) $r;
            }, $rows)];
    }],

    ['DELETE', '/api/custom-sources/{slot}', function (string $slot) {
        exiger_module('zouhir');
        exiger_permission('manage_users');
        $s = source_libre($slot);
        if ($s === null) {
            throw new ErreurHttp(404, 'Source personnalisée introuvable');
        }
        requete('DELETE FROM zouhir_public_sources WHERE source_slot = ?', [$slot]);
        requete('DELETE FROM custom_sources WHERE slot = ?', [$slot]);
        if (!in_array(url_texte('drop_table'), ['false', '0'], true)) {
            requete("DROP TABLE IF EXISTS `{$s['table_name']}`");
        }
        return null;
    }],
];
