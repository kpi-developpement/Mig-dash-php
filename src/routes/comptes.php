<?php
/** Connexion, comptes et rôles. */
declare(strict_types=1);

// --------------------------------------------------------------------------
// Contrôles des comptes
// --------------------------------------------------------------------------
function compte_en_json(array $u): array
{
    return ['id' => (int) $u['id'], 'username' => $u['username'], 'role' => $u['role'], 'active' => (bool) $u['active'],
        'must_change_password' => (bool) $u['must_change_password'], 'departements' => departements_du_compte($u),
        'modules' => modules_choisis($u), 'modules_effectifs' => modules_effectifs($u), 'droits' => droits_du_compte($u)];
}

/** Un délégué ne voit que les comptes restreints entièrement dans son périmètre. */
function compte_visible(?array $gestion, array $cible): bool
{
    if ($gestion === null) {
        return true;
    }
    $d = departements_du_compte($cible);
    return role_limite($cible['role']) && $d && !array_diff($d, $gestion);
}

/** Un délégué n'accorde ni rôle, ni département, ni onglet au-delà des siens. */
function verifier_delegation(array $acteur, ?array $gestion, string $role, ?array $depts, ?array $modules): void
{
    if ($gestion === null) {
        return;
    }
    if (!role_limite($role)) {
        throw new ErreurHttp(403, 'Vous ne pouvez attribuer que des rôles limités à des départements.');
    }
    $perms = permissions_role($role);
    if (array_diff($perms, permissions_role($acteur['role'])) || array_intersect($perms, ['manage_users', 'manage_users_scoped'])) {
        throw new ErreurHttp(403, 'Ce rôle donne des droits supérieurs aux vôtres.');
    }
    $hors = array_unique(array_diff($depts ?? [], $gestion));
    if ($hors) {
        sort($hors);
        throw new ErreurHttp(403, 'Département(s) hors de votre périmètre : ' . codes_departements($hors));
    }
    if ($modules !== null) {
        $hors = array_unique(array_diff($modules, array_diff(modules_effectifs($acteur), ['admin'])));
        if ($hors) {
            sort($hors);
            throw new ErreurHttp(403, 'Onglet(s) non autorisé(s) : ' . implode(', ', $hors));
        }
        if (!$modules) {
            // « Aucune case » vaudrait « tous les onglets du rôle ».
            throw new ErreurHttp(400, 'Cochez explicitement les onglets accordés.');
        }
    }
}

function exiger_role_existant(string $role): void
{
    if (info_role($role) === null) {
        throw new ErreurHttp(400, 'Rôle invalide. Autorisés : ' . implode(', ', array_column(liste_roles(), 'name')));
    }
}

function departements_valides(array $depts): array
{
    $codes = array_keys(DEPARTEMENTS);
    $invalides = array_unique(array_diff($depts, $codes));
    if ($invalides) {
        sort($invalides);
        throw new ErreurHttp(400, 'Département(s) non géré(s) : ' . codes_departements($invalides)
            . '. Départements autorisés : ' . codes_departements($codes) . '.');
    }
    $depts = array_unique($depts);
    sort($depts);
    if (!$depts) {
        throw new ErreurHttp(400, 'Sélectionnez au moins un département pour ce rôle.');
    }
    return $depts;
}

function modules_valides(string $role, array $modules): array
{
    $permis = modules_du_role($role);
    $invalides = array_diff($modules, $permis);
    if ($invalides) {
        throw new ErreurHttp(400, "Module(s) non disponible(s) pour le rôle « $role » : " . implode(', ', $invalides)
            . '. Modules autorisés : ' . implode(', ', $permis) . '.');
    }
    return array_values(array_intersect(array_keys(MODULES), $modules));
}

/** Personne n'accorde un droit qu'il n'a pas. */
function droits_valides(array $acteur, array $droits): array
{
    $inconnus = array_diff($droits, array_keys(DROITS));
    if ($inconnus) {
        throw new ErreurHttp(400, 'Droit(s) inconnu(s) : ' . implode(', ', $inconnus));
    }
    $droits = array_unique($droits);
    sort($droits);
    $hors = array_diff($droits, droits_du_compte($acteur));
    if ($hors) {
        throw new ErreurHttp(403, 'Droit(s) que vous ne possédez pas : ' . implode(', ', array_map(function ($d) {
            return DROITS[$d];
        }, $hors)));
    }
    return $droits;
}

/** Remplace les accès d'un compte dans user_departements, user_modules ou user_permissions. */
function enregistrer_acces(string $table, string $colonne, int $userId, array $valeurs): void
{
    requete("DELETE FROM $table WHERE user_id = ?", [$userId]);
    foreach ($valeurs as $v) {
        inserer($table, ['user_id' => $userId, $colonne => $v]);
    }
}

function compte_ou_404(string $id): array
{
    $u = ctype_digit($id) ? ligne('SELECT * FROM users WHERE id = ?', [(int) $id]) : null;
    if ($u === null) {
        throw new ErreurHttp(404, 'Utilisateur introuvable');
    }
    return $u;
}

function role_en_json(array $r): array
{
    return $r + ['nb_users' => (int) valeur('SELECT COUNT(*) FROM users WHERE role = ?', [$r['name']])];
}

return [
    ['GET', '/api/health', function () {
        try {
            valeur('SELECT 1');
        } catch (PDOException $e) {
            throw new ErreurHttp(503, 'Base MySQL indisponible');
        }
        return ['status' => 'ok', 'database' => 'connected', 'version' => '5.0.0'];
    }],

    // ----------------------------------------------------------------------
    // Connexion
    // ----------------------------------------------------------------------
    ['POST', '/api/auth/login', function () {
        $nom = $_POST['username'] ?? null;
        $mdp = $_POST['password'] ?? null;
        if (!is_string($nom) || !is_string($mdp)) {
            throw new ErreurHttp(422, 'Identifiant et mot de passe requis.');
        }
        $u = ligne('SELECT * FROM users WHERE username = ? LIMIT 1', [$nom]);
        if ($u === null || !$u['active'] || !verifier_mot_de_passe($mdp, $u['password_hash'])) {
            throw new ErreurHttp(401, 'Identifiants invalides');
        }
        return ['access_token' => creer_jeton($u), 'token_type' => 'bearer', 'username' => $u['username'],
            'role' => $u['role'], 'must_change_password' => (bool) $u['must_change_password']];
    }],

    ['GET', '/api/auth/me', function () {
        $u = utilisateur();
        try {
            gel_automatique(); // rattrapage si la tâche planifiée n'est pas installée
        } catch (Throwable $e) {
            error_log('[MIG] Gel automatique : ' . $e->getMessage());
        }
        $info = info_role($u['role']);
        $catalogue = [];
        foreach (MODULES as $cle => $m) {
            $catalogue[] = ['key' => $cle, 'label' => $m[0], 'permission' => $m[1]];
        }
        return ['id' => (int) $u['id'], 'username' => $u['username'], 'role' => $u['role'],
            'must_change_password' => (bool) $u['must_change_password'],
            'departements' => role_limite($u['role']) ? departements_du_compte($u) : [],
            'role_label' => $info['label'] ?? null, 'permissions' => $info['permissions'] ?? [],
            'modules' => modules_effectifs($u), 'modules_catalog' => $catalogue, 'droits' => droits_du_compte($u)];
    }],

    ['POST', '/api/auth/change-password', function () {
        $u = utilisateur();
        $c = corps_json();
        $nouveau = (string) champ($c, 'new_password', 'texte', '');
        if (!verifier_mot_de_passe((string) champ($c, 'current_password', 'texte', ''), $u['password_hash'])) {
            throw new ErreurHttp(400, 'Mot de passe actuel incorrect');
        }
        if (mb_strlen($nouveau) < 6) {
            throw new ErreurHttp(400, 'Nouveau mot de passe trop court (min 6)');
        }
        requete('UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = ? WHERE id = ?',
            [hacher_mot_de_passe($nouveau), maintenant(), (int) $u['id']]);
        return ['status' => 'ok'];
    }],

    // ----------------------------------------------------------------------
    // Comptes
    // ----------------------------------------------------------------------
    ['GET', '/api/users', function () {
        $acteur = utilisateur();
        $gestion = perimetre_gestion($acteur);
        $r = [];
        foreach (lignes('SELECT * FROM users ORDER BY id') as $u) {
            if (($gestion === null || $u['id'] != $acteur['id']) && compte_visible($gestion, $u)) {
                $r[] = compte_en_json($u);
            }
        }
        return $r;
    }],

    ['POST', '/api/users', function () {
        $acteur = utilisateur();
        $gestion = perimetre_gestion($acteur);
        $c = corps_json();
        $nom = longueur((string) champ($c, 'username', 'texte', ''), "Nom d'utilisateur", 3, 64);
        $mdp = longueur((string) champ($c, 'password', 'texte', ''), 'Mot de passe', 6);
        $role = champ($c, 'role', 'texte', 'viewer');
        $depts = champ($c, 'departements', 'entiers', []);
        $modules = champ($c, 'modules', 'textes', []);
        exiger_role_existant($role);
        verifier_delegation($acteur, $gestion, $role, $depts, $modules);
        if (valeur('SELECT id FROM users WHERE username = ?', [$nom]) !== null) {
            throw new ErreurHttp(400, "Nom d'utilisateur déjà pris");
        }
        $depts = role_limite($role) ? departements_valides($depts) : [];
        $modules = modules_valides($role, $modules);
        $droits = droits_valides($acteur, champ($c, 'droits', 'textes', []));
        $id = transaction(function () use ($nom, $mdp, $role, $depts, $modules, $droits) {
            $date = maintenant();
            $id = inserer('users', ['username' => $nom, 'password_hash' => hacher_mot_de_passe($mdp), 'role' => $role,
                'active' => 1, 'must_change_password' => 1, 'created_at' => $date, 'updated_at' => $date]);
            enregistrer_acces('user_departements', 'departement', $id, $depts);
            enregistrer_acces('user_modules', 'module', $id, $modules);
            enregistrer_acces('user_permissions', 'permission', $id, $droits);
            return $id;
        });
        return cree(compte_en_json(compte_ou_404((string) $id)));
    }],

    ['PATCH', '/api/users/{id}', function (string $id) {
        $acteur = utilisateur();
        $gestion = perimetre_gestion($acteur);
        $u = compte_ou_404($id);
        $soi = $u['id'] == $acteur['id'];
        if (!compte_visible($gestion, $u) || ($gestion !== null && $soi)) {
            throw new ErreurHttp(404, 'Utilisateur introuvable');
        }
        $c = corps_json();
        $nouveauRole = champ($c, 'role', 'texte');
        if ($nouveauRole !== null && $nouveauRole !== $acteur['role'] && (string) $acteur['id'] === $id) {
            // Sinon le seul administrateur peut se retirer l'administration sans retour possible.
            throw new ErreurHttp(400, 'Impossible de changer son propre rôle');
        }
        $depts = champ($c, 'departements', 'entiers');
        $modules = champ($c, 'modules', 'textes');
        $droits = champ($c, 'droits', 'textes');
        $actif = champ($c, 'active', 'booleen');
        $mdp = champ($c, 'new_password', 'texte');
        if ($mdp !== null) {
            longueur($mdp, 'Mot de passe', 6);
        }
        verifier_delegation($acteur, $gestion, $nouveauRole ?? $u['role'], $depts, $modules);
        transaction(function () use ($acteur, $u, $soi, $nouveauRole, $depts, $modules, $droits, $actif, $mdp) {
            $id = (int) $u['id'];
            $role = $nouveauRole ?? $u['role'];
            if ($nouveauRole !== null) {
                exiger_role_existant($role);
                requete('UPDATE users SET role = ? WHERE id = ?', [$role, $id]);
                if (!role_limite($role)) {
                    enregistrer_acces('user_departements', 'departement', $id, []);
                }
            }
            if ($depts !== null) {
                if (!role_limite($role)) {
                    throw new ErreurHttp(400, 'Ce rôle a accès à tous les départements.');
                }
                enregistrer_acces('user_departements', 'departement', $id, departements_valides($depts));
            } elseif ($nouveauRole !== null && role_limite($role) && !departements_du_compte($u)) {
                throw new ErreurHttp(400, 'Sélectionnez au moins un département pour ce rôle.');
            }
            if ($droits !== null) {
                enregistrer_acces('user_permissions', 'permission', $id, droits_valides($acteur, $droits));
            }
            if ($modules !== null) {
                enregistrer_acces('user_modules', 'module', $id, modules_valides($role, $modules));
            } elseif ($nouveauRole !== null) { // ne garder que les onglets encore autorisés
                enregistrer_acces('user_modules', 'module', $id, array_intersect(modules_choisis($u), modules_du_role($role)));
            }
            if ($actif !== null) {
                if ($soi && !$actif) {
                    throw new ErreurHttp(400, 'Impossible de se désactiver soi-même');
                }
                requete('UPDATE users SET active = ? WHERE id = ?', [$actif, $id]);
            }
            if ($mdp !== null) {
                requete('UPDATE users SET password_hash = ?, must_change_password = 1 WHERE id = ?', [hacher_mot_de_passe($mdp), $id]);
            }
            requete('UPDATE users SET updated_at = ? WHERE id = ?', [maintenant(), $id]);
        });
        return compte_en_json(compte_ou_404($id));
    }],

    ['DELETE', '/api/users/{id}', function (string $id) {
        $acteur = utilisateur();
        $gestion = perimetre_gestion($acteur);
        if ((string) $acteur['id'] === $id) {
            throw new ErreurHttp(400, 'Impossible de se supprimer soi-même');
        }
        $u = compte_ou_404($id);
        if (!compte_visible($gestion, $u)) {
            throw new ErreurHttp(404, 'Utilisateur introuvable');
        }
        try {
            transaction(function () use ($u) {
                foreach (['user_departements', 'user_modules', 'user_permissions'] as $table) {
                    requete("DELETE FROM $table WHERE user_id = ?", [(int) $u['id']]);
                }
                requete('DELETE FROM users WHERE id = ?', [(int) $u['id']]);
            });
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1451) {
                throw $e;
            }
            throw new ErreurHttp(409, "Ce compte a déjà importé ou modifié des données : désactivez-le plutôt que de le supprimer, "
                . "pour garder l'historique.");
        }
        return null;
    }],

    // ----------------------------------------------------------------------
    // Rôles
    // ----------------------------------------------------------------------
    ['GET', '/api/roles', function () {
        $acteur = utilisateur();
        $roles = liste_roles();
        if (perimetre_gestion($acteur) !== null) {
            // Délégué : uniquement les rôles qu'il peut attribuer.
            $miens = permissions_role($acteur['role']);
            $roles = array_values(array_filter($roles, function ($r) use ($miens) {
                return $r['uses_departements'] && !array_diff($r['permissions'], $miens)
                    && !array_intersect($r['permissions'], ['manage_users', 'manage_users_scoped']);
            }));
        }
        return array_map('role_en_json', $roles);
    }],

    ['POST', '/api/roles', function () {
        $admin = exiger_permission('manage_users');
        $c = corps_json();
        $nom = strtolower(trim(longueur((string) champ($c, 'name', 'texte', ''), 'Identifiant', 2, 32)));
        $label = trim(longueur((string) champ($c, 'label', 'texte', ''), 'Libellé', 2, 64));
        $limite = champ($c, 'uses_departements', 'booleen', false);
        $delegue = champ($c, 'can_manage_accounts', 'booleen', false);
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,31}$/D', $nom)) {
            throw new ErreurHttp(400, 'Identifiant invalide : 2 à 32 caractères, lettres minuscules, '
                . 'chiffres, « - » ou « _ », sans espace ni accent.');
        }
        if (info_role($nom) !== null) {
            throw new ErreurHttp(400, "Le rôle « $nom » existe déjà.");
        }
        foreach (liste_roles() as $r) {
            if (mb_strtolower(trim($r['label'])) === mb_strtolower($label)) {
                throw new ErreurHttp(400, "Un rôle porte déjà le libellé « $label ».");
            }
        }
        if ($delegue && !$limite) {
            throw new ErreurHttp(400, 'La délégation des comptes exige un rôle limité à des départements.');
        }
        transaction(function () use ($nom, $label, $limite, $delegue, $c, $admin) {
            inserer('custom_roles', ['name' => $nom, 'label' => $label, 'uses_departements' => $limite,
                'can_upload' => champ($c, 'can_upload', 'booleen', false), 'created_by' => (int) $admin['id'],
                'created_at' => maintenant()]);
            if ($delegue) {
                inserer('role_delegations', ['role_name' => $nom, 'can_manage_accounts' => 1]);
            }
        });
        return cree(role_en_json(info_role($nom)));
    }],

    ['DELETE', '/api/roles/{nom}', function (string $nom) {
        exiger_permission('manage_users');
        if (isset(ROLES_INTEGRES[$nom])) {
            throw new ErreurHttp(400, 'Les rôles intégrés ne peuvent pas être supprimés.');
        }
        $r = info_role($nom);
        if ($r === null) {
            throw new ErreurHttp(404, 'Rôle introuvable.');
        }
        $nb = role_en_json($r)['nb_users'];
        if ($nb) {
            throw new ErreurHttp(400, "$nb compte(s) utilisent ce rôle : changez-leur de rôle avant de le supprimer.");
        }
        transaction(function () use ($nom) {
            requete('DELETE FROM role_delegations WHERE role_name = ?', [$nom]);
            requete('DELETE FROM custom_roles WHERE name = ?', [$nom]);
        });
        return null;
    }],
];
