// Comptes et accès : utilisateurs, rôles, départements, onglets et droits.
import { creerEtat, h } from '../dom.js'
import { aPermission, envoyer, json, session } from '../api.js'
import { choixDepartements } from '../composants/choix-departements.js'
import { champ, modale } from '../composants/modale.js'
import { deptCode, deptTooltip } from '../departements.js'
import { basculer } from '../formats.js'

const PAGES_PRIME = [['prime', 'Prime Conducteur'], ['chef', 'Chef d’équipe'], ['zone', 'Responsable de zone']]
const libelleRole = (r) => (r.builtin === false ? r.label : r.name)
const identifiant = (texte) => texte.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim()
  .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 32)

export function pageComptes() {
  const moi = session.utilisateur
  // Délégué : gère seulement des comptes de son périmètre, avec ses propres onglets.
  const delegue = !aPermission('manage_users')
  const catalogue = (moi.modules_catalog || []).filter((m) => !delegue || (m.key !== 'admin' && (moi.modules || []).includes(m.key)))
  const mesDroits = moi.droits || []
  const etat = creerEtat({ comptes: [], roles: [], chargement: true, erreur: null, fenetre: null })
  const role = (nom) => etat.roles.find((r) => r.name === nom)
  const parDepartement = (nom) => !!role(nom)?.uses_departements

  const charger = async () => {
    try {
      const [comptes, roles] = await Promise.all([json('/api/users'), json('/api/roles')])
      etat.changer({ comptes, roles, erreur: null })
    } catch (e) { etat.changer({ erreur: e.message }) }
    finally { etat.changer({ chargement: false }) }
  }
  charger()

  const fermer = () => etat.changer({ fenetre: null })
  /** Exécute une action du tableau ; en cas de refus, recharge pour rétablir l'affichage. */
  const agir = async (action) => {
    etat.changer({ erreur: null })
    let erreur = null
    try { await action() } catch (e) { erreur = e.message }
    await charger()
    if (erreur) etat.changer({ erreur })
  }
  const modifier = (id, patch) => json(`/api/users/${id}`, envoyer('PATCH', patch))

  // ---------------------------------------------------------------- Champs communs

  /** Onglets accessibles : aucune case cochée = tous les onglets du rôle. */
  function choixOnglets(nomRole, valeur, changer) {
    const permissions = role(nomRole)?.permissions
    const proposes = permissions ? catalogue.filter((m) => permissions.includes(m.permission)) : catalogue
    const garder = (liste) => changer(proposes.filter((m) => liste.includes(m.key)).map((m) => m.key))
    return h('div', { class: 'module-picker' },
      h('div', { class: 'module-picker-head' },
        h('span', { class: 'field-hint' }, valeur.length === 0 ? `Aucune case cochée : accès à tous les onglets du rôle (${proposes.length}).`
          : `${valeur.length} onglet${valeur.length > 1 ? 's' : ''} accordé${valeur.length > 1 ? 's' : ''}.`),
        h('span', { class: 'dms-menu-actions' }, h('button', { type: 'button', onclick: () => garder(proposes.map((m) => m.key)) }, 'Tout cocher'),
          h('button', { type: 'button', onclick: () => changer([]) }, 'Tout décocher'))),
      h('div', { class: 'module-grid' }, proposes.map((m) => h('label', { class: `module-chip ${valeur.includes(m.key) ? 'is-on' : ''}` },
        h('input', { type: 'checkbox', checked: valeur.includes(m.key), onchange: () => garder(basculer(valeur, m.key)) }), h('span', null, m.label)))))
  }
  /** Droits par page : modifier les barèmes, figer le mois. On n'accorde que ses propres droits. */
  const choixDroits = (valeur, changer) => mesDroits.length > 0 && h('div', { class: 'module-picker' }, h('table', { class: 'droits-table' },
    h('thead', null, h('tr', null, ['Page', 'Modifier les barèmes', 'Figer / défiger le mois'].map((t) => h('th', null, t)))),
    h('tbody', null, PAGES_PRIME.map(([page, libelle]) => h('tr', null, h('td', null, libelle), ['parametres', 'figer'].map((action) => {
      const droit = `${action}:${page}`
      return h('td', null, mesDroits.includes(droit)
        ? h('input', { type: 'checkbox', checked: valeur.includes(droit), onchange: () => changer(basculer(valeur, droit).sort()),
          'aria-label': `${action === 'figer' ? 'Figer' : 'Modifier les barèmes'} — ${libelle}` })
        : h('span', { class: 'dept-all', title: 'Vous ne possédez pas ce droit' }, '—'))
    }))))))

  /** État d'une fenêtre : saisie, envoi, erreur. */
  function fenetre(initial, enregistrer, contenu) {
    const f = creerEtat({ ...initial, occupe: false, erreur: null })
    const valider = async () => {
      f.changer({ occupe: true, erreur: null })
      try { await enregistrer(f); fermer(); charger() }
      catch (e) { f.changer({ erreur: e.message, occupe: false }) }
    }
    etat.changer({ fenetre: () => contenu(f, { erreur: f.erreur, occupe: f.occupe, fermer, valider }) })
  }

  // ---------------------------------------------------------------- Fenêtres

  function nouvelUtilisateur() {
    const depts = choixDepartements('nouveau-depts', delegue ? moi.departements || [] : undefined)
    fenetre({ username: '', password: '', role: role('viewer') ? 'viewer' : etat.roles[0]?.name || 'viewer', departements: [], modules: [], droits: [] },
      async (f) => {
        if (delegue && !f.modules.length) throw new Error('Cochez les onglets accordés à ce compte.')
        const limite = parDepartement(f.role)
        if (limite && !f.departements.length) throw new Error('Sélectionnez au moins un département pour ce rôle.')
        await json('/api/users', envoyer('POST', { username: f.username, password: f.password, role: f.role, departements: limite ? f.departements : [], modules: f.modules, droits: f.droits }))
      },
      (f, options) => modale({ titre: 'Nouvel utilisateur', action: 'Créer', ...options },
        champ("Nom d'utilisateur", { value: f.username, required: true, minlength: 3, autofocus: true, autocomplete: 'off', oninput: (e) => f.changer({ username: e.target.value }) }),
        champ('Mot de passe initial', { type: 'text', value: f.password, required: true, minlength: 6, autocomplete: 'off', oninput: (e) => f.changer({ password: e.target.value }) }),
        h('label', { class: 'login-label' }, 'Rôle', h('select', { value: f.role, onchange: (e) => f.changer({ role: e.target.value }) },
          etat.roles.map((r) => h('option', { value: r.name }, libelleRole(r))))),
        parDepartement(f.role) ? h('div', { class: 'login-label' }, h('label', { for: 'nouveau-depts' }, 'Départements autorisés'),
          depts({ valeur: f.departements, invalide: !!f.erreur && !f.departements.length, changer: (departements) => f.changer({ departements, erreur: null }) }),
          h('span', { class: 'field-hint' }, 'Le compte ne verra que les données de ces départements.'))
          : h('p', { class: 'field-hint field-hint-block' }, `Le rôle ${libelleRole(role(f.role) || { name: f.role })} a accès à tous les départements.`),
        h('div', { class: 'login-label' }, h('span', null, 'Accès aux onglets'), choixOnglets(f.role, f.modules, (modules) => f.changer({ modules }))),
        mesDroits.length > 0 && h('div', { class: 'login-label' }, h('span', null, 'Droits sur les barèmes et le figement'),
          choixDroits(f.droits, (droits) => f.changer({ droits })), h('span', { class: 'field-hint' }, 'Aucune case : consultation seule des barèmes.'))))
  }

  function modifierDepartements(u, nouveauRole = u.role) {
    const depts = choixDepartements('compte-depts', delegue ? moi.departements || [] : undefined)
    fenetre({ departements: u.departements || [] },
      async (f) => {
        if (!f.departements.length) throw new Error('Sélectionnez au moins un département.')
        await modifier(u.id, { departements: f.departements, ...(nouveauRole !== u.role ? { role: nouveauRole } : {}) })
      },
      (f, options) => modale({ titre: `Départements — ${u.username}`, action: 'Enregistrer', ...options },
        nouveauRole !== u.role && h('p', { class: 'field-hint field-hint-block' }, 'Passage au rôle ', h('b', null, nouveauRole), ' : choisissez les départements que ce compte pourra consulter.'),
        h('div', { class: 'login-label' }, h('label', { for: 'compte-depts' }, 'Départements autorisés'),
          depts({ valeur: f.departements, invalide: !!f.erreur, changer: (departements) => f.changer({ departements, erreur: null }) }))))
  }

  const modifierAcces = (u) => fenetre({ modules: u.modules || [], droits: u.droits || [] },
    (f) => modifier(u.id, { modules: f.modules, droits: f.droits }),
    (f, options) => modale({ titre: `Accès et droits — ${u.username}`, action: 'Enregistrer', ...options },
      choixOnglets(u.role, f.modules, (modules) => f.changer({ modules })),
      mesDroits.length > 0 && [h('h3', { class: 'modal-subtitle' }, 'Droits sur les barèmes et le figement'), choixDroits(f.droits, (droits) => f.changer({ droits }))]))

  const nouveauMotDePasse = (u) => fenetre({ password: '' }, (f) => modifier(u.id, { new_password: f.password }),
    (f, options) => modale({ titre: `Réinitialiser le mot de passe — ${u.username}`, action: 'Réinitialiser', ...options },
      champ('Nouveau mot de passe', { type: 'text', value: f.password, required: true, minlength: 6, autofocus: true, autocomplete: 'off', oninput: (e) => f.changer({ password: e.target.value }) },
        h('span', { class: 'field-hint' }, '6 caractères au minimum. Le compte devra le changer à la prochaine connexion.'))))

  function nouveauRole() {
    const caseACocher = (titre, aide, coche, changer, desactive) => h('label', { class: `check-row ${desactive ? 'check-row-disabled' : ''}` },
      h('input', { type: 'checkbox', checked: coche, disabled: desactive, onchange: (e) => changer(e.target.checked) }),
      h('span', null, h('strong', null, titre), h('span', { class: 'field-hint' }, aide)))
    fenetre({ label: '', nom: null, limite: true, importer: false, gerer: false },
      (f) => json('/api/roles', envoyer('POST', { name: f.nom ?? identifiant(f.label), label: f.label.trim(), uses_departements: f.limite, can_upload: f.importer, can_manage_accounts: f.limite && f.gerer })),
      (f, options) => {
        const nom = f.nom ?? identifiant(f.label)
        const pris = etat.roles.some((r) => r.name === nom)
        return modale({ titre: 'Nouveau rôle', action: 'Créer le rôle', bloque: pris || !nom, ...options },
          champ('Nom du rôle', { value: f.label, required: true, minlength: 2, maxlength: 64, placeholder: 'ex. Chef de secteur', autofocus: true, oninput: (e) => f.changer({ label: e.target.value }) }),
          champ('Identifiant', { value: nom, required: true, pattern: '[a-z0-9][a-z0-9_\\-]{1,31}', oninput: (e) => f.changer({ nom: e.target.value.toLowerCase() }) },
            h('span', { class: `field-hint ${pris ? 'field-hint-error' : ''}` }, pris ? 'Cet identifiant existe déjà.' : 'Minuscules, chiffres, « - » ou « _ ». Non modifiable ensuite.')),
          caseACocher('Limité à des départements', f.limite ? 'Chaque compte de ce rôle devra choisir ses départements à la création et ne verra que ceux-ci.' : 'Les comptes de ce rôle verront tous les départements.',
            f.limite, (limite) => f.changer({ limite })),
          caseACocher('Peut importer des fichiers', 'La consultation est toujours autorisée. L’administration reste réservée au rôle admin.', f.importer, (importer) => f.changer({ importer })),
          caseACocher('Peut créer des comptes dans son périmètre', f.limite ? 'Ses comptes pourront créer et gérer des comptes uniquement sur leurs propres départements, sans donner plus de droits qu’ils n’en ont.'
            : 'Réservé aux rôles limités à des départements.', f.limite && f.gerer, (gerer) => f.changer({ gerer }), !f.limite))
      })
  }

  // ---------------------------------------------------------------- Tableaux

  const mini = (texte, onclick, attributs, danger) => h('button', { type: 'button', class: `slot-mini-btn ${danger ? 'slot-mini-btn-danger' : ''}`, onclick, ...attributs }, texte)
  const etiquette = (texte, titre) => h('span', { class: 'dept-tag', title: titre }, texte)

  function ligneCompte(u) {
    const cestMoi = u.id === moi.id
    const limite = parDepartement(u.role)
    const changerRole = (nouveau) => {
      if (parDepartement(nouveau) && !(limite && u.departements?.length)) { modifierDepartements(u, nouveau); charger() }
      else agir(() => modifier(u.id, { role: nouveau }))
    }
    return h('tr', { cle: u.id }, h('td', null, u.id),
      h('td', null, h('strong', null, u.username), cestMoi && h('span', { class: 'tag-self' }, ' (vous)')),
      h('td', null, h('select', { value: u.role, disabled: cestMoi, 'aria-label': `Rôle de ${u.username}`, onchange: (e) => changerRole(e.target.value) },
        !role(u.role) && h('option', { value: u.role }, u.role), etat.roles.map((r) => h('option', { value: r.name }, libelleRole(r))))),
      h('td', null, h('div', { class: 'dept-cell' },
        !limite ? h('span', { class: 'dept-all' }, 'Tous')
          : !u.departements?.length ? h('span', { class: 'tag-warn', title: 'Compte créé avant la gestion par département : accès à tous les départements' }, 'Tous — à définir')
            : h('span', { class: 'dept-tags' }, u.departements.map((d) => etiquette(deptCode(d), deptTooltip(d)))),
        limite && mini('Modifier', () => modifierDepartements(u)))),
      h('td', null, h('div', { class: 'dept-cell' }, h('span', { class: 'dept-tags' },
        u.modules?.length ? u.modules.map((m) => etiquette((moi.modules_catalog || []).find((c) => c.key === m)?.label || m)) : h('span', { class: 'dept-all' }, `Tous (${u.modules_effectifs?.length || 0})`),
        u.droits?.length > 0 && etiquette(`✎ ${u.droits.length} droit${u.droits.length > 1 ? 's' : ''}`, u.droits.join(', '))), mini('Modifier', () => modifierAcces(u)))),
      h('td', null, h('input', { type: 'checkbox', checked: u.active, disabled: cestMoi, 'aria-label': `Compte ${u.username} actif`, onchange: (e) => agir(() => modifier(u.id, { active: e.target.checked })) })),
      h('td', null, u.must_change_password ? h('span', { class: 'tag-warn' }, 'MDP à changer') : '—'),
      h('td', null, mini('Reset MDP', () => nouveauMotDePasse(u)), ' ',
        mini('Suppr.', () => { if (window.confirm(`Supprimer le compte « ${u.username} » ?`)) agir(() => json(`/api/users/${u.id}`, { method: 'DELETE' })) }, { disabled: cestMoi }, true)))
  }
  const ligneRole = (r) => h('tr', { cle: r.name }, h('td', null, h('strong', null, r.label), r.builtin && h('span', { class: 'role-builtin' }, 'intégré')), h('td', null, h('code', null, r.name)),
    h('td', null, h('span', { class: `role-flag ${r.uses_departements ? 'role-flag-on' : ''}` }, r.uses_departements ? 'Limité aux départements du compte' : 'Tous les départements')),
    h('td', { class: 'role-perms' }, r.permissions.includes('manage_users') ? 'Administration complète'
      : `${r.can_upload ? 'Consultation + import de fichiers' : 'Consultation'}${r.can_manage_accounts ? ' + création de comptes (périmètre)' : ''}`),
    h('td', null, r.nb_users),
    h('td', null, r.builtin ? h('span', { class: 'dept-all' }, '—') : mini('Suppr.',
      () => { if (window.confirm(`Supprimer le rôle « ${r.label} » ?`)) agir(() => json(`/api/roles/${encodeURIComponent(r.name)}`, { method: 'DELETE' })) },
      { disabled: r.nb_users > 0, title: r.nb_users > 0 ? 'Changez d’abord le rôle des comptes concernés' : null }, true)))
  const tableau = (titres, lignes) => h('div', { class: 'users-scroll' }, h('table', { class: 'users-table' }, h('thead', null, h('tr', null, titres.map((t) => h('th', null, t)))), h('tbody', null, lignes)))
  const bloc = (titre, bouton, onclick, contenu) => h('div', { class: 'users-page' }, h('div', { class: 'users-header' }, h('h2', null, titre), h('button', { type: 'button', class: 'btn-primary', onclick }, bouton)), contenu)

  return () => h('section', { class: 'admin-panel', cle: 'comptes' },
    h('div', { class: 'admin-panel-head' }, h('p', null, delegue
      ? `Gestion des comptes de votre périmètre : ${(moi.departements || []).map(deptCode).join(', ') || 'aucun département'}.`
      : 'Administration des utilisateurs et des rôles de l’application.')),
    etat.erreur && h('div', { class: 'upload-error', role: 'alert' }, etat.erreur),
    h('div', { class: 'admin-section-body' },
      bloc('Gestion des utilisateurs', '+ Nouvel utilisateur', nouvelUtilisateur, tableau(['ID', 'Nom', 'Rôle', 'Départements', 'Accès', 'Actif', 'Statut', 'Actions'],
        etat.chargement ? h('tr', null, h('td', { colspan: 8 }, 'Chargement…')) : etat.comptes.map(ligneCompte))),
      !delegue && bloc('Rôles', '+ Nouveau rôle', nouveauRole, tableau(['Rôle', 'Identifiant', 'Départements', 'Droits', 'Comptes', 'Actions'], etat.roles.map(ligneRole)))),
    etat.fenetre?.())
}
