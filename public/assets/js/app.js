// Point d'entrée : session, menu, barre du haut, filtres de dates et pages.
import { creerEtat, demarrer, h } from './dom.js'
import { adresse, aPermission, chargerProfil, deconnexion, session, voitOnglet } from './api.js'
import { icone, infobulle } from './icones.js'
import { deptCode } from './departements.js'
import { fenetreMotDePasse, pageConnexion } from './pages/connexion.js'
import { barreRapports, creerRapport, pageSuivi, RAPPORTS } from './pages/suivi.js'
import { pagePrime } from './pages/prime.js'
import { pageChef } from './pages/chef.js'
import { pageZone } from './pages/zone.js'
import { pageZouheir } from './pages/zouheir.js'
import { pagePowerbi } from './pages/powerbi.js'
import { pageComptes } from './pages/comptes.js'

/** Menu : seules les pages autorisées pour le compte apparaissent. [clé, libellé, titre] */
const MENU = [
  ['Suivi des CR', [['mig', 'Migration', 'Suivi Migration'], ['p1', 'P1', 'Suivi P1'], ['bte', 'BTE / BTW', 'Suivi BTE / BTW'], ['wsf', 'WSF', 'Suivi WSF']]],
  ['Primes', [['prime', 'Prime Conducteur', 'Prime Conducteur'], ['chef', 'Chef d’équipe', 'Prime Chef d’équipe'], ['zone', 'Responsable de zone', 'Primes par zone']]],
  ['Données et analyses', [['zouhir', 'Données Zouheir', 'Données Zouheir'], ['powerbi', 'Visualisation Power BI', 'Visualisation Power BI']]],
  ['Administration', [['admin', 'Comptes et accès', 'Comptes et accès']]],
]
const PAGES = { prime: pagePrime, chef: pageChef, zone: pageZone, zouhir: pageZouheir, powerbi: pagePowerbi, admin: pageComptes }
const SUIVI = RAPPORTS.map(([cle]) => cle)
const FILTRES_VIDES = { date_import_from: '', date_import_to: '', date_metier_from: '', date_metier_to: '' }
const CLE_MENU = 'kyntus.sidebar.collapsed'

const lireReduit = () => { try { return localStorage.getItem(CLE_MENU) === '1' } catch { return false } }
const etat = creerEtat({ onglet: null, reduit: lireReduit(), mobile: false, filtres: FILTRES_VIDES, motDePasse: null })
const vueConnexion = pageConnexion()
let rapports = null
let page = null // { cle, vue }

const autorise = (cle) => voitOnglet(cle) && (cle !== 'admin' || aPermission('manage_users') || aPermission('manage_users_scoped'))
const ongletsVisibles = () => MENU.flatMap(([, pages]) => pages).filter(([cle]) => autorise(cle))

function chargerRapports() {
  const q = new URLSearchParams(Object.entries(etat.filtres).filter(([, v]) => v))
  Object.values(rapports).forEach((r) => r.charger(q.toString() ? `?${q}` : ''))
}
/** Ouvre une page (créée à l'ouverture, oubliée à la fermeture). */
function vuePage(cle) {
  if (!rapports) {
    rapports = Object.fromEntries(SUIVI.filter(autorise).map((c) => [c, creerRapport(c)]))
    chargerRapports()
  }
  if (page?.cle !== cle) {
    page?.vue.quitter?.()
    page = { cle, vue: rapports[cle] ? pageSuivi(cle, rapports[cle]) : PAGES[cle]() }
  }
  return page.vue()
}
const ouvrir = (onglet) => { etat.changer({ onglet, mobile: false }); location.hash = onglet }
window.addEventListener('hashchange', () => etat.changer({ onglet: location.hash.slice(1) }))

function menu(actif) {
  const { reduit } = etat
  const titreBouton = reduit ? 'Développer le menu' : 'Réduire le menu'
  const basculer = () => {
    etat.changer({ reduit: !reduit })
    try { localStorage.setItem(CLE_MENU, reduit ? '0' : '1') } catch { /* stockage indisponible */ }
  }
  return [
    h('div', { class: `sb-overlay ${etat.mobile ? 'is-open' : ''}`, onclick: () => etat.changer({ mobile: false }), 'aria-hidden': 'true' }),
    h('aside', { class: `sidebar ${reduit ? 'is-collapsed' : ''} ${etat.mobile ? 'is-mobile-open' : ''}`, 'aria-label': 'Navigation principale' },
      h('div', { class: 'sb-brand' },
        h('img', { src: adresse(`assets/img/kyntus-${reduit ? 'symbole' : 'logo'}.png`), alt: 'Kyntus', class: reduit ? 'sb-symbol' : 'sb-logo' }),
        h('button', { type: 'button', class: 'sb-close-mobile', onclick: () => etat.changer({ mobile: false }), 'aria-label': 'Fermer le menu' }, icone('close'))),
      h('nav', { class: 'sb-nav' }, MENU.map(([titre, pages]) => {
        const visibles = pages.filter(([cle]) => autorise(cle))
        return visibles.length > 0 && h('div', { class: 'sb-section' }, h('div', { class: 'sb-section-title' }, reduit ? h('span', { class: 'sb-dot' }) : titre),
          visibles.map(([cle, libelle]) => h('button', { type: 'button', class: `sb-item ${actif === cle ? 'is-active' : ''}`, 'aria-current': actif === cle ? 'page' : null,
            'aria-label': libelle, title: reduit ? libelle : null, onclick: () => ouvrir(cle) }, icone(cle === 'mig' ? 'migration' : cle), !reduit && h('span', { class: 'sb-label' }, libelle))))
      })),
      h('button', { type: 'button', class: 'sb-toggle', onclick: basculer, 'aria-label': titreBouton, title: titreBouton }, icone(reduit ? 'expand' : 'collapse', 18), !reduit && h('span', null, 'Réduire le menu'))),
  ]
}

function barreHaut(titre) {
  const u = session.utilisateur
  const depts = u.departements || []
  const role = ['admin', 'manager', 'viewer'].includes(u.role) ? u.role : u.role_label || u.role
  return h('header', { class: 'topbar' },
    h('button', { type: 'button', class: 'topbar-menu', onclick: () => etat.changer({ mobile: true }), 'aria-label': 'Ouvrir le menu' }, icone('menu')),
    h('div', { class: 'topbar-title' }, h('h1', null, titre)),
    h('div', { class: 'topbar-user' },
      h('div', { class: 'user-chip', title: depts.length ? `Départements : ${depts.map(deptCode).join(', ')}` : 'Tous les départements' },
        h('span', { class: 'user-avatar', 'aria-hidden': 'true' }, u.username[0]?.toUpperCase()),
        h('span', { class: 'user-meta' }, h('strong', null, u.username), h('small', null, `${role}${depts.length ? ` · ${depts.length} dép.` : ''}`))),
      h('button', { type: 'button', class: 'icon-btn', onclick: ouvrirMotDePasse, title: 'Mon mot de passe', 'aria-label': 'Mon mot de passe' }, icone('key', 18)),
      h('button', { type: 'button', class: 'icon-btn', onclick: deconnexion, title: 'Déconnexion', 'aria-label': 'Déconnexion' }, icone('logout', 18))))
}
const ouvrirMotDePasse = () => etat.changer({ motDePasse: fenetreMotDePasse(() => etat.changer({ motDePasse: null })) })

function filtresDates() {
  const changer = (filtres) => { etat.changer({ filtres }); chargerRapports() }
  const date = (cle, attributs) => h('input', { type: 'date', value: etat.filtres[cle], ...attributs, onchange: (e) => changer({ ...etat.filtres, [cle]: e.target.value }) })
  const groupe = (libelle, cle) => h('div', { class: 'filter-field' }, h('label', { for: `f-${cle}` }, libelle), date(`${cle}_from`, { id: `f-${cle}` }),
    h('span', { 'aria-hidden': 'true' }, '→'), date(`${cle}_to`, { 'aria-label': `${libelle} (fin)` }))
  return h('div', { class: 'filter-bar', cle: 'filtres' }, h('span', { class: 'filter-bar-title' }, icone('filter', 16), ' Filtres'),
    groupe('Date d’import', 'date_import'), groupe('Date métier', 'date_metier'),
    Object.values(etat.filtres).some(Boolean) && h('button', { type: 'button', class: 'btn-link-plain', onclick: () => changer(FILTRES_VIDES) }, 'Réinitialiser'),
    infobulle('Perf = OK / total · Perf projetée = (OK + attente / 2) / total · Taux de transformation = Completed / total', 'Définitions'))
}

function application() {
  const u = session.utilisateur
  if (session.chargement) return h('div', { class: 'app-loading app-splash', cle: 'attente' }, h('img', { src: adresse('assets/img/kyntus-logo.png'), alt: 'Kyntus' }), h('span', { class: 'login-spinner' }))
  if (!u) return vueConnexion()
  if (u.must_change_password && !etat.motDePasse) etat.motDePasse = fenetreMotDePasse(() => etat.changer({ motDePasse: null }))
  const onglets = ongletsVisibles()
  if (!onglets.length) return h('div', { class: 'app-loading', cle: 'sans-acces' }, 'Aucun accès n’est attribué à ce compte. Contactez un administrateur. ',
    h('button', { type: 'button', class: 'btn-link', onclick: deconnexion }, 'Déconnexion'))
  const [cle, , titre] = onglets.find(([c]) => c === (etat.onglet ?? location.hash.slice(1))) || onglets[0]
  // Première connexion : aucune donnée n'est chargée avant le changement de mot de passe.
  const contenu = u.must_change_password ? null : vuePage(cle)
  return h('div', { class: `app-shell ${etat.reduit ? 'sb-collapsed' : ''}`, cle: 'application' }, menu(cle),
    h('div', { class: 'app-content' }, barreHaut(titre),
      contenu && SUIVI.includes(cle) && [filtresDates(), barreRapports(rapports, cle, ouvrir)],
      h('main', { class: 'app-main' }, contenu)),
    etat.motDePasse?.())
}

demarrer(document.getElementById('app'), application)
chargerProfil()
