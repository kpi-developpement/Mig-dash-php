<?php
/** Barèmes modifiables et figement mensuel des pages Prime. */
declare(strict_types=1);

function exiger_page(string $page): array
{
    $u = utilisateur();
    if (!isset(PAGES_PRIME[$page])) {
        throw new ErreurHttp(404, 'Page inconnue');
    }
    return exiger_module($page);
}

function noms_utilisateurs(): array
{
    return array_column(lignes('SELECT id, username FROM users'), 'username', 'id');
}

function lire_baremes(string $page, array $u): array
{
    $courant = baremes_courants($page);
    $fige = mois_fige($page, url_texte('period'));
    $gel = $fige ? lire_json($fige['parametres']) : [];
    $noms = noms_utilisateurs();
    $droits = droits_du_compte($u);
    $catalogue = array_map(function ($i) use ($courant, $gel) {
        return $i + ['courant' => $courant[$i['cle']], 'fige' => $gel[$i['cle']] ?? null];
    }, catalogue($page));
    $labels = array_column($catalogue, 'label', 'cle');
    $historique = [];
    foreach (lignes('SELECT * FROM prime_parametres_historique WHERE page = ? ORDER BY id DESC LIMIT 30', [$page]) as $h) {
        $historique[] = ['cle' => $h['cle'], 'label' => $labels[$h['cle']] ?? $h['cle'], 'avant' => lire_json($h['avant']),
            'apres' => lire_json($h['apres']), 'par' => $noms[$h['user_id']] ?? null, 'le' => iso_minutes($h['at'])];
    }
    return ['page' => $page, 'titre' => PAGES_PRIME[$page], 'peut_modifier' => in_array("parametres:$page", $droits, true),
        'peut_figer' => in_array("figer:$page", $droits, true), 'catalogue' => $catalogue,
        'total_ponderations' => total_ponderations($courant), 'mois_fige' => info_figement($fige, $noms),
        'historique' => $historique];
}

return [
    ['GET', '/api/parametres/{page}', function (string $page) {
        return lire_baremes($page, exiger_page($page));
    }],

    ['PUT', '/api/parametres/{page}', function (string $page) {
        $u = exiger_page($page);
        exiger_droit($u, "parametres:$page");
        $c = corps_json()['changements'] ?? [];
        foreach (is_array($c) ? $c : [null] as $champs) {
            if (!is_array($champs)) {
                throw new ErreurHttp(422, 'Champ « changements » invalide.');
            }
        }
        modifier_baremes($page, $c, (int) $u['id']);
        return lire_baremes($page, $u);
    }],

    ['GET', '/api/parametres/{page}/figements', function (string $page) {
        exiger_page($page);
        $noms = noms_utilisateurs();
        return array_map(function ($f) use ($noms) {
            return ['period' => $f['period'], 'actif' => (bool) $f['actif'], 'fige_le' => iso_minutes($f['fige_le']),
                'fige_par' => $noms[$f['fige_par']] ?? null, 'motif' => $f['motif'],
                'defige_le' => iso_minutes($f['defige_le']), 'defige_par' => $noms[$f['defige_par']] ?? null];
        }, lignes('SELECT * FROM mois_figes WHERE page = ? ORDER BY period DESC, id DESC', [$page]));
    }],

    ['POST', '/api/parametres/{page}/figements/{mois}', function (string $page, string $mois) {
        $u = exiger_page($page);
        exiger_droit($u, "figer:$page");
        if (!est_mois($mois)) {
            throw new ErreurHttp(422, 'Mois attendu au format AAAA-MM');
        }
        $motif = champ(corps_json(), 'motif', 'texte');
        if ($motif !== null) {
            longueur($motif, 'Motif', 0, 500);
        }
        if (mois_fige($page, $mois)) {
            throw new ErreurHttp(409, "$mois est déjà figé pour cette page.");
        }
        figer_mois($page, $mois, (int) $u['id'], $motif);
        return cree(info_figement(mois_fige($page, $mois), noms_utilisateurs()));
    }],

    ['DELETE', '/api/parametres/{page}/figements/{mois}', function (string $page, string $mois) {
        $u = exiger_page($page);
        exiger_droit($u, "figer:$page");
        $motif = trim((string) champ(corps_json(), 'motif', 'texte', ''));
        $f = mois_fige($page, $mois);
        if ($f === null) {
            throw new ErreurHttp(404, "Ce mois n'est pas figé.");
        }
        if ($motif === '') {
            throw new ErreurHttp(422, 'Indiquez le motif du défigement.');
        }
        longueur($motif, 'Motif', 1, 500);
        requete('UPDATE mois_figes SET actif = 0, defige_par = ?, defige_le = ?, motif = ? WHERE id = ?',
            [(int) $u['id'], maintenant(), trim("{$f['motif']}\nDéfigé : $motif"), (int) $f['id']]);
        return ['period' => $mois, 'actif' => false];
    }],
];
