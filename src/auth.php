<?php
/** Connexion (bcrypt + jeton JWT), rôles, onglets, droits fins et périmètre départemental. */
declare(strict_types=1);

const ROLES_INTEGRES = [
    'admin' => ['Administrateur', ['delete_data', 'manage_powerbi', 'manage_users', 'upload_reports', 'view_reports']],
    'manager' => ['Manager', ['upload_reports', 'view_reports']],
    'viewer' => ['Lecteur', ['view_reports']],
];
/** Rôles qui voient toujours tous les départements. */
const ROLES_SANS_LIMITE = ['admin', 'viewer'];

/** Onglets de l'application : clé => [libellé, permission minimale]. */
const MODULES = [
    'mig' => ['Migration', 'view_reports'],
    'p1' => ['P1', 'view_reports'],
    'bte' => ['BTE / BTW', 'view_reports'],
    'wsf' => ['WSF', 'view_reports'],
    'zouhir' => ['Données Zouheir', 'view_reports'],
    'prime' => ['Prime Conducteur', 'view_reports'],
    'chef' => ["Chef d'équipe", 'view_reports'],
    'zone' => ['Responsable de zone', 'view_reports'],
    'powerbi' => ['Visualisation PowerBI', 'view_reports'],
    'admin' => ['Panneau admin', 'manage_users'],
];

// --------------------------------------------------------------------------
// Mots de passe et jetons
// --------------------------------------------------------------------------
function hacher_mot_de_passe(string $clair): string
{
    return password_hash(substr($clair, 0, 72), PASSWORD_BCRYPT, ['cost' => 12]);
}

function verifier_mot_de_passe(string $clair, string $hash): bool
{
    return password_verify(substr($clair, 0, 72), $hash);
}

function b64url(string $v): string
{
    return rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
}

function creer_jeton(array $u): string
{
    $maintenant = time();
    $corps = b64url('{"alg":"HS256","typ":"JWT"}') . '.' . b64url(json([
        'sub' => (string) $u['id'], 'username' => $u['username'], 'role' => $u['role'],
        'iat' => $maintenant, 'exp' => $maintenant + env_int('JWT_EXPIRE_HOURS', 12) * 3600,
    ]));
    return $corps . '.' . b64url(hash_hmac('sha256', $corps, jwt_secret(), true));
}

/** Contenu d'un jeton valide, ou null. */
function lire_jeton(string $jeton): ?array
{
    $p = explode('.', $jeton);
    if (count($p) !== 3) {
        return null;
    }
    $entete = json_decode((string) base64_decode(strtr($p[0], '-_', '+/')), true);
    if (!is_array($entete) || ($entete['alg'] ?? '') !== 'HS256') {
        return null;
    }
    if (!hash_equals(b64url(hash_hmac('sha256', "$p[0].$p[1]", jwt_secret(), true)), $p[2])) {
        return null;
    }
    $corps = json_decode((string) base64_decode(strtr($p[1], '-_', '+/')), true);
    return is_array($corps) && (int) ($corps['exp'] ?? 0) > time() ? $corps : null;
}

/** Compte connecté, relu en base à chaque requête (un compte désactivé perd l'accès aussitôt). */
function utilisateur(): array
{
    static $u = null;
    if ($u !== null) {
        return $u;
    }
    $entete = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(\S+)$/i', $entete, $m)) {
        throw new ErreurHttp(401, 'Not authenticated');
    }
    $corps = lire_jeton($m[1]);
    if ($corps === null) {
        throw new ErreurHttp(401, 'Token invalide ou expiré');
    }
    $l = ligne('SELECT * FROM users WHERE id = ?', [(int) ($corps['sub'] ?? 0)]);
    if ($l === null || !$l['active']) {
        throw new ErreurHttp(401, 'Utilisateur inconnu ou désactivé');
    }
    return $u = $l;
}

// --------------------------------------------------------------------------
// Rôles
// --------------------------------------------------------------------------
/** Description d'un rôle intégré ou créé ; null s'il n'existe pas. */
function info_role(string $role): ?array
{
    if (isset(ROLES_INTEGRES[$role])) {
        [$libelle, $perms] = ROLES_INTEGRES[$role];
        return ['name' => $role, 'label' => $libelle, 'builtin' => true,
            'uses_departements' => !in_array($role, ROLES_SANS_LIMITE, true),
            'can_upload' => in_array('upload_reports', $perms, true),
            'can_manage_accounts' => in_array('manage_users', $perms, true), 'permissions' => $perms];
    }
    $r = ligne('SELECT r.*, d.can_manage_accounts FROM custom_roles r
        LEFT JOIN role_delegations d ON d.role_name = r.name WHERE r.name = ?', [$role]);
    if ($r === null) {
        return null;
    }
    $gere = $r['can_manage_accounts'] && $r['uses_departements'];
    $perms = ['view_reports'];
    if ($r['can_upload']) {
        array_unshift($perms, 'upload_reports');
    }
    if ($gere) {
        array_unshift($perms, 'manage_users_scoped'); // limité à son périmètre, jamais global
    }
    return ['name' => $r['name'], 'label' => $r['label'], 'builtin' => false,
        'uses_departements' => (bool) $r['uses_departements'], 'can_upload' => (bool) $r['can_upload'],
        'can_manage_accounts' => (bool) $gere, 'permissions' => $perms];
}

function liste_roles(): array
{
    return array_map('info_role', array_merge(array_keys(ROLES_INTEGRES),
        colonne('SELECT name FROM custom_roles ORDER BY label')));
}

function permissions_role(string $role): array
{
    return info_role($role)['permissions'] ?? [];
}

function role_limite(string $role): bool
{
    return info_role($role)['uses_departements'] ?? false;
}

/** Onglets qu'un rôle peut recevoir. */
function modules_du_role(string $role): array
{
    $perms = permissions_role($role);
    $res = [];
    foreach (MODULES as $cle => $m) {
        if (in_array($m[1], $perms, true) || ($cle === 'admin' && in_array('manage_users_scoped', $perms, true))) {
            $res[] = $cle;
        }
    }
    return $res;
}

/** Onglets enregistrés pour le compte (vide = tous ceux du rôle). */
function modules_choisis(array $u): array
{
    $l = colonne('SELECT module FROM user_modules WHERE user_id = ?', [$u['id']]);
    return array_values(array_intersect(array_keys(MODULES), $l));
}

/** Onglets réellement accessibles ; un administrateur garde toujours le Panneau admin. */
function modules_effectifs(array $u): array
{
    $permis = modules_du_role($u['role']);
    $res = array_intersect(modules_choisis($u), $permis) ?: $permis;
    if (in_array('admin', $permis, true)) {
        $res[] = 'admin';
    }
    return array_values(array_intersect(array_keys(MODULES), $res));
}

function departements_du_compte(array $u): array
{
    return array_map('intval', colonne('SELECT departement FROM user_departements
        WHERE user_id = ? ORDER BY departement', [$u['id']]));
}

/** Droits fins : modifier les barèmes, figer un mois. L'administrateur les a tous. */
function droits_du_compte(array $u): array
{
    if (in_array('manage_users', permissions_role($u['role']), true)) {
        $d = array_keys(DROITS);
    } else {
        $d = array_intersect(colonne('SELECT permission FROM user_permissions WHERE user_id = ?', [$u['id']]),
            array_keys(DROITS));
    }
    sort($d);
    return array_values($d);
}

// --------------------------------------------------------------------------
// Contrôles d'accès (à appeler au début de chaque route)
// --------------------------------------------------------------------------
function exiger_permission(string $permission): array
{
    $u = utilisateur();
    if (!in_array($permission, permissions_role($u['role']), true)) {
        throw new ErreurHttp(403, "Permission requise : $permission");
    }
    return $u;
}

function exiger_module(string $module): array
{
    $u = utilisateur();
    if (!in_array($module, modules_effectifs($u), true)) {
        throw new ErreurHttp(403, 'Accès non autorisé : ' . MODULES[$module][0]);
    }
    return $u;
}

function exiger_droit(array $u, string $droit): void
{
    if (!in_array($droit, droits_du_compte($u), true)) {
        throw new ErreurHttp(403, 'Droit requis : ' . DROITS[$droit]);
    }
}

/** Périmètre du compte : null = tous les départements, sinon la liste autorisée. */
function perimetre(array $u): ?array
{
    return role_limite($u['role']) ? (departements_du_compte($u) ?: null) : null;
}

/** Combine la sélection demandée et le périmètre autorisé (403 si tout est hors périmètre). */
function departements_autorises(array $demandes, ?array $perimetre): ?array
{
    $demandes = array_values(array_unique($demandes));
    sort($demandes);
    if ($perimetre === null) {
        return $demandes ?: null;
    }
    if (!$demandes) {
        return $perimetre;
    }
    $ok = array_values(array_intersect($demandes, $perimetre));
    if (!$ok) {
        throw new ErreurHttp(403, 'Département(s) hors de votre périmètre : ' . codes_departements($demandes));
    }
    return $ok;
}

/** Gestion des comptes : null = globale (admin), liste = limitée au périmètre du délégué. */
function perimetre_gestion(array $u): ?array
{
    $perms = permissions_role($u['role']);
    if (in_array('manage_users', $perms, true)) {
        return null;
    }
    if (in_array('manage_users_scoped', $perms, true)) {
        return departements_du_compte($u);
    }
    throw new ErreurHttp(403, 'Permission requise : gestion des comptes');
}
