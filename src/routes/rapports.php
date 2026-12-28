<?php
/** Pages de lecture : Migration, P1, BTE, WSF et les trois pages Prime (écran + Excel). */
declare(strict_types=1);

const TYPE_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

/** Départements demandés : ?dept=13&dept=84 */
function url_departements(): array
{
    return array_map(function ($v) {
        if (!preg_match('/^\d{1,3}$/', $v)) {
            throw new ErreurHttp(422, 'Paramètre « dept » : numéro de département attendu.');
        }
        return (int) $v;
    }, url_liste('dept'));
}

function fichier_excel(string $debut, array $data, string $contenu): ReponseFichier
{
    $d = $data['meta']['departements'] ?? null;
    $partie = $d ? implode('-', array_map('deux', $d)) : 'tous';
    if (strlen($partie) > 60) {
        $partie = count($d) . '_departements';
    }
    return new ReponseFichier($contenu, TYPE_XLSX, "{$debut}_{$partie}_" . ($data['meta']['period'] ?? 'sans_mois') . '.xlsx');
}

function prime_demandee(): array
{
    return prime_du_compte(exiger_module('prime'), url_departements(), url_texte('period'),
        url_liste('samedis_racc'), url_liste('samedis_sav'));
}

return [
    ['GET', '/api/reports/mig', function () {
        return rapport_mig(perimetre(exiger_module('mig')));
    }],
    ['GET', '/api/reports/p1', function () {
        return rapport_p1(perimetre(exiger_module('p1')), url_entier('semaine_ref'));
    }],
    ['GET', '/api/reports/bte', function () {
        return rapport_bte(perimetre(exiger_module('bte')), url_texte('semaine_ref'));
    }],
    ['GET', '/api/reports/wsf', function () {
        return rapport_wsf(perimetre(exiger_module('wsf')), url_entier('semaine_ref'));
    }],
    ['GET', '/api/reports/prime', 'prime_demandee'],
    ['GET', '/api/reports/conducteur', 'prime_demandee'], // ancienne adresse
    ['GET', '/api/reports/prime/export', function () {
        $d = prime_demandee();
        return fichier_excel('prime', $d, export_prime($d, $d['meta']['departements'] ?? null));
    }],
    ['GET', '/api/reports/chef', function () {
        return chef_du_compte(exiger_module('chef'), url_departements(), url_texte('period'));
    }],
    ['GET', '/api/reports/chef/export', function () {
        $d = chef_du_compte(exiger_module('chef'), url_departements(), url_texte('period'));
        return fichier_excel('chef_equipe', $d, export_chef($d));
    }],
    ['GET', '/api/reports/zone', function () {
        return zone_du_compte(exiger_module('zone'), url_departements(), url_texte('period'));
    }],
    ['GET', '/api/reports/zone/export', function () {
        $d = zone_du_compte(exiger_module('zone'), url_departements(), url_texte('period'));
        return fichier_excel('responsable_zone', $d, export_zone($d));
    }],
];
