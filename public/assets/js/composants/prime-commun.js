// Partie commune aux trois pages de prime : chargement, mois, export, messages.
import { creerEtat, h } from '../dom.js'
import { json, telecharger } from '../api.js'
import { infobulle } from '../icones.js'
import { pluriel } from '../formats.js'

const SELECTION_VIDE = () => ({ depts: [], samedisRacc: [], samedisSav: [] })
const DELAI_MAX = 180000

function requete({ depts, samedisRacc, samedisSav }, periode) {
  const q = new URLSearchParams()
  depts.forEach((d) => q.append('dept', d))
  if (periode) q.append('period', periode)
  samedisRacc.forEach((d) => q.append('samedis_racc', d))
  samedisSav.forEach((d) => q.append('samedis_sav', d))
  const s = q.toString()
  return s ? `?${s}` : ''
}

/** Données d'une page de prime. `adresseApi` : /api/reports/prime, /chef ou /zone. */
export function creerPrime(adresseApi, fichierExport) {
  const p = creerEtat({ donnees: null, chargement: true, export: false, erreur: null, selection: SELECTION_VIDE(), periode: '' })
  let demande = 0
  let enCours = null

  p.actualiser = async () => {
    const numero = ++demande
    enCours?.abort()
    const controle = new AbortController()
    enCours = controle
    const minuterie = setTimeout(() => controle.abort(), DELAI_MAX)
    p.changer({ chargement: true, erreur: null })
    try {
      const donnees = await json(adresseApi + requete(p.selection, p.periode), { signal: controle.signal })
      if (numero === demande) p.changer({ donnees })
    } catch (e) {
      if (numero === demande) p.changer({ erreur: e.name === 'AbortError'
        ? 'Le calcul prend plus de 3 minutes. Vérifiez la connexion au serveur, puis réessayez.' : e.message })
    } finally {
      clearTimeout(minuterie)
      if (numero === demande) p.changer({ chargement: false })
    }
  }
  p.arreter = () => { demande++; enCours?.abort() }
  p.appliquer = (selection) => { p.changer({ selection }); p.actualiser() }
  /** Changer de mois : les samedis du mois précédent ne s'appliquent plus. */
  p.choisirMois = (periode) => {
    p.changer({ periode, selection: { ...SELECTION_VIDE(), depts: p.selection.depts } })
    p.actualiser()
  }
  p.exporter = async () => {
    p.changer({ export: true, erreur: null })
    try { await telecharger(`${adresseApi}/export${requete(p.selection, p.periode)}`, fichierExport) }
    catch (e) { p.changer({ erreur: e.message }) }
    finally { p.changer({ export: false }) }
  }
  p.occupe = () => p.chargement || p.export
  p.pret = () => !p.chargement && !p.erreur && !!p.donnees
  return p
}

export const entete = (texte, aide, compteur) => h('div', { class: 'cond-header' },
  h('div', null, h('p', { class: 'cond-header-sub' }, `${texte} `, infobulle(aide, 'En savoir plus'))),
  compteur && h('div', { class: 'cond-header-count', 'aria-live': 'polite' }, compteur))

export const actions = (p, note) => h('div', { class: 'prime-actions' },
  h('button', { type: 'button', class: 'btn-primary', onclick: p.exporter, disabled: p.occupe() || !p.donnees }, p.export ? 'Export en cours…' : '⬇ Exporter Excel'),
  h('button', { type: 'button', class: 'btn-secondary', onclick: p.actualiser, disabled: p.occupe() }, p.chargement ? 'Actualisation…' : '↻ Actualiser'),
  h('span', { class: 'prime-actions-hint' }, note))

export function choixMois(p, note) {
  const mois = p.donnees?.meta.periods_disponibles || []
  return mois.length > 0 && h('div', { class: 'zh-import-options', cle: 'mois' },
    h('label', { for: 'mois-prime' }, 'Mois de calcul'),
    h('select', { id: 'mois-prime', value: p.periode || p.donnees.meta.period || '', disabled: p.occupe(), onchange: (e) => p.choisirMois(e.target.value) },
      mois.map((m) => h('option', { value: m }, m))),
    note && h('span', null, note))
}

export const attente = (p, titre, texte) => p.chargement && h('section', { class: 'prime-loading', role: 'status', 'aria-live': 'polite', cle: 'attente' },
  h('span', { class: 'prime-loading-spinner', 'aria-hidden': 'true' }),
  h('div', { class: 'prime-loading-body' }, h('h3', null, titre), h('p', null, texte)))

export const erreurPrime = (p) => !p.chargement && p.erreur && h('div', { role: 'alert', class: 'upload-error prime-error-retry', cle: 'erreur' },
  h('span', null, `Erreur : ${p.erreur}`), h('button', { type: 'button', class: 'btn-secondary', onclick: p.actualiser }, 'Réessayer'))

const ETATS = { disponible: ['Fichier disponible', 'src-ok'], manquant: ['Fichier manquant', 'src-missing'], a_verifier: ['Fichier à vérifier', 'src-check'] }

/** État des fichiers nécessaires à la page. */
export function etatSources(sources, periode) {
  if (!sources?.length) return null
  const aTraiter = sources.filter((s) => s.statut !== 'disponible').length
  return h('details', { class: 'src-status', open: aTraiter > 0, cle: 'sources' },
    h('summary', null, `État des fichiers sources ${periode ? `· ${periode}` : ''} — ${aTraiter === 0 ? 'tous les fichiers nécessaires sont disponibles'
      : `${pluriel(aTraiter, 'fichier')} à traiter sur ${sources.length}`}`),
    h('table', { class: 'src-table' },
      h('thead', null, h('tr', null, ['Fichier attendu', 'Statut', 'Indicateurs concernés', 'Action / détail'].map((t) => h('th', null, t)))),
      h('tbody', null, sources.map((s) => {
        const [texte, classe] = ETATS[s.statut] || ETATS.a_verifier
        return h('tr', null, h('td', null, h('strong', null, s.fichier)), h('td', null, h('span', { class: `src-badge ${classe}` }, texte)),
          h('td', null, s.indicateurs.join(', ')), h('td', { class: 'src-msg' }, s.message || '—'))
      }))))
}

/** Messages : `avertissements` et `erreurs` = [{ titre, texte }]. */
export function messages(avertissements, erreurs, resume, ouvertJusqua) {
  if (!avertissements.length && !erreurs.length) return null
  return h('section', { class: 'prime-guidance', role: 'status', cle: 'messages' }, h('div', { class: 'prime-guidance-list' },
    avertissements.map((a) => h('div', { class: 'prime-guidance-item chef-warning' }, a.titre && h('strong', null, a.titre), h('p', null, a.texte))),
    erreurs.length > 0 && h('details', { class: 'prime-guidance-other', open: erreurs.length <= ouvertJusqua },
      h('summary', null, resume), h('ul', null, erreurs.map((e) => h('li', null, h('strong', null, e.titre), ` : ${e.texte}`))))))
}

/** Petits raccourcis pour écrire les tableaux au format Excel. */
export const td = (classe, contenu, attributs) => h('td', { class: classe, ...attributs }, contenu)
export const th = (classe, contenu, attributs) => h('th', { class: classe, ...attributs }, contenu)
/** « KPI Point\nMIN » → texte sur deux lignes. */
export const lignes = (texte) => texte.split('\n').map((l, i) => (i ? [h('br'), l] : l))
export const colonnes = (classes) => h('colgroup', null, classes.map((c) => h('col', { class: c })))
