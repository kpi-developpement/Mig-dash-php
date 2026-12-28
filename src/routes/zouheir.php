<?php
/** Page « Données Zouheir » : import, reconnaissance, état et parcours des fichiers mensuels. */
declare(strict_types=1);

function exiger_purge(): int
{
    exiger_module('zouhir');
    exiger_permission('delete_data');
    if (env('ENABLE_MANUAL_PURGE') !== '1') {
        throw new ErreurHttp(403, 'Purge historique désactivée ; les mois sont conservés.');
    }
    return url_entier('keep', 2, 1, 24);
}

return [
    ['POST', '/api/zouhir/import', function () {
        exiger_module('zouhir');
        $u = exiger_permission('upload_reports');
        set_time_limit(0);
        [$chemin, $nom] = fichier_recu();
        $slot = ($_POST['slot'] ?? '') ?: null;
        if ($slot !== null && !a_pour_categorie($slot, 'prime_extra', 'chef')) {
            throw new ErreurMetier('Le type indiqué ne correspond à aucun import à mois manuel.');
        }
        return importer_zouhir($chemin, $nom, (int) $u['id'], $slot, ($_POST['period'] ?? '') ?: null);
    }],

    ['POST', '/api/zouhir/detect', function () {
        exiger_module('zouhir');
        exiger_permission('upload_reports');
        [$chemin, $nom] = fichier_recu(false);
        try {
            $slot = detecter_source($nom, lire_fichier($chemin)->colonnes);
        } catch (ErreurMetier $e) {
            return ['slot' => null, 'label' => null, 'requires_month' => false, 'message' => $e->getMessage()];
        }
        return ['slot' => $slot, 'label' => SOURCES[$slot]['label'],
            'requires_month' => $slot === 'prime_gem_nok' || !empty(SOURCES[$slot]['mois_a_choisir']), 'message' => null];
    }],

    ['GET', '/api/zouhir/slots', function () {
        exiger_module('zouhir');
        return etat_sources();
    }],

    ['GET', '/api/zouhir/import-history', function () {
        exiger_module('zouhir');
        $r = [];
        foreach (lignes("SELECT * FROM import_log WHERE report_type LIKE 'zouhir:%' ORDER BY imported_at DESC, id DESC LIMIT "
            . url_entier('limit', 30, 1, 100)) as $l) {
            $r[] = ['id' => (int) $l['id'], 'slot' => substr($l['report_type'], 7), 'file_name' => $l['file_name'],
                'imported_at' => iso($l['imported_at']), 'nb_rows_source' => (int) $l['nb_rows_source'],
                'nb_rows_new' => (int) $l['nb_rows_new'], 'nb_rows_updated' => (int) $l['nb_rows_updated'], 'error' => $l['error']];
        }
        return $r;
    }],

    ['GET', '/api/zouhir/admin/purge-preview', function () {
        return plan_purge(exiger_purge());
    }],

    ['POST', '/api/zouhir/admin/purge', function () {
        return ['deleted' => purger(exiger_purge())];
    }],

    ['GET', '/api/zouhir/{slot}', function (string $slot) {
        $u = exiger_module('zouhir');
        if (!isset(SOURCES[$slot])) {
            throw new ErreurHttp(404, "Source inconnue : $slot.");
        }
        $f = ['page' => url_entier('page', 1, 1, 1000000), 'page_size' => url_entier('page_size', 50, 1, 1000),
            'departement' => url_entier('departement'), 'period' => url_texte('period'), 'search' => url_texte('search'),
            'sort_col' => url_texte('sort_col'), 'sort_dir' => url_texte('sort_dir') ?? 'asc', 'perimetre' => perimetre($u)];
        if (!in_array($f['sort_dir'], ['asc', 'desc'], true)) {
            throw new ErreurHttp(422, 'Paramètre « sort_dir » : asc ou desc.');
        }
        if ($f['departement'] !== null) {
            departements_autorises([$f['departement']], $f['perimetre']);
        }
        return parcourir_source($slot, $f);
    }],
];
