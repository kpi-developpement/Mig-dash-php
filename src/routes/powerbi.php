<?php
/** Lien du rapport Power BI affiché dans l'application (une seule ligne, id = 1). */
declare(strict_types=1);

const TITRE_POWERBI = 'Tableau de bord Power BI';

function config_powerbi(): array
{
    $c = ligne('SELECT * FROM powerbi_config WHERE id = 1');
    return ['title' => $c['title'] ?? TITRE_POWERBI, 'embed_url' => $c['embed_url'] ?? '',
        'enabled' => (bool) ($c['enabled'] ?? true), 'updated_at' => iso($c['updated_at'] ?? null)];
}

/** Accepte uniquement un lien HTTPS de Power BI / Microsoft Fabric. */
function lien_powerbi(string $lien): string
{
    $lien = trim($lien);
    if ($lien === '') {
        return '';
    }
    $u = parse_url($lien) ?: [];
    if (strtolower($u['scheme'] ?? '') !== 'https') {
        throw new ErreurHttp(400, 'Le lien Power BI doit utiliser HTTPS.');
    }
    if (!preg_match('/(^|\.)(powerbi\.com|fabric\.microsoft\.com)$/D', strtolower($u['host'] ?? ''))
        || in_array(strtolower($u['host']), ['powerbi.com', 'fabric.microsoft.com'], true)) {
        throw new ErreurHttp(400, 'URL non reconnue. Utilisez un lien Power BI / Microsoft Fabric officiel.');
    }
    return $lien;
}

return [
    ['GET', '/api/admin/powerbi', function () {
        exiger_module('powerbi');
        return config_powerbi();
    }],

    ['PUT', '/api/admin/powerbi', function () {
        $u = exiger_permission('manage_powerbi');
        $c = corps_json();
        $titre = trim(longueur((string) champ($c, 'title', 'texte', TITRE_POWERBI), 'Titre', 0, 160)) ?: TITRE_POWERBI;
        $lien = lien_powerbi(longueur((string) champ($c, 'embed_url', 'texte', ''), 'Lien', 0, 2048));
        requete('INSERT INTO powerbi_config (id, title, embed_url, enabled, updated_by, updated_at) VALUES (1, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE title = VALUES(title), embed_url = VALUES(embed_url), enabled = VALUES(enabled),
            updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
            [$titre, $lien, champ($c, 'enabled', 'booleen', true), (int) $u['id'], maintenant()]);
        return config_powerbi();
    }],
];
