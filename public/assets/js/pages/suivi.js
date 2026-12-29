// Pages « Suivi des CR » : Migration, P1, BTE / BTW et WSF.
import { choisirFichier, creerEtat, h } from '../dom.js'
import { aPermission, json } from '../api.js'
import { compresser } from '../envoi.js'
import { pctFr } from '../formats.js'

const EXTENSIONS = '.xlsx,.xls,.xlsm'
export const RAPPORTS = [['mig', 'Migration'], ['p1', 'P1'], ['bte', 'BTE / BTW'], ['wsf', 'WSF']]

/** Données d'un rapport : chargement selon les filtres de dates, et import d'un fichier. */
export function creerRapport(type) {
  const r = creerEtat({ donnees: null, chargement: false, envoi: false, erreur: null, survol: false })
  let demande = 0
  let requete = ''

  r.charger = async (nouvelleRequete = requete) => {
    requete = nouvelleRequete
    const numero = ++demande
    r.changer({ chargement: true, erreur: null })
    try {
      const donnees = await json(`/api/reports/${type}${requete}`)
      if (numero === demande) r.changer({ donnees })
    } catch (e) {
      if (numero === demande) r.changer({ erreur: e.message })
    } finally {
      if (numero === demande) r.changer({ chargement: false })
    }
  }
  r.importer = async (fichier) => {
    r.changer({ envoi: true, erreur: null })
    try {
      const corps = new FormData()
      corps.append('file', await compresser(fichier))
      await json(`/api/imports/${type}`, { method: 'POST', body: corps })
      await r.charger()
    } catch (e) { r.changer({ erreur: e.message }) }
    finally { r.changer({ envoi: false }) }
  }
  return r
}

const occupe = (r) => r.chargement || r.envoi
const aDesDonnees = (r) => (r.donnees?.meta?.nb_lignes_source || 0) > 0

/** Dépôt d'un fichier par glisser-déposer. */
const zoneDepot = (r, autorise, deposer) => ({
  ondragover: (e) => { e.preventDefault(); if (autorise && !r.survol) r.changer({ survol: true }) },
  ondragleave: (e) => { if (!e.currentTarget.contains(e.relatedTarget)) r.changer({ survol: false }) },
  ondrop: (e) => {
    e.preventDefault()
    r.changer({ survol: false })
    const fichier = e.dataTransfer?.files?.[0]
    if (autorise && fichier) deposer(fichier)
  },
})

/** Les quatre cases en haut des pages de suivi : état de chaque fichier et import. */
export function barreRapports(rapports, actif, ouvrir) {
  const peutImporter = aPermission('upload_reports')
  return h('div', { class: 'workspace-bar' }, RAPPORTS.filter(([cle]) => rapports[cle]).map(([cle, libelle]) => {
    const r = rapports[cle]
    const statut = occupe(r) ? 'loading' : r.erreur ? 'error' : aDesDonnees(r) ? 'ok' : 'empty'
    const importer = (f) => { ouvrir(cle); r.importer(f) }
    return h('div', { class: `slot slot-${statut} ${actif === cle ? 'active' : ''} ${r.survol ? 'slot-drag' : ''}`, cle,
      role: 'button', tabindex: 0, onclick: () => ouvrir(cle),
      onkeydown: (e) => { if (e.key === 'Enter' && e.target === e.currentTarget) ouvrir(cle) },
      ...zoneDepot(r, peutImporter, importer) },
    h('div', { class: 'slot-header' }, h('span', { class: `slot-dot slot-dot-${statut}` }), h('span', { class: 'slot-label' }, libelle)),
    h('div', { class: 'slot-body' },
      h('div', { class: 'slot-desc' }, aDesDonnees(r) ? `${r.donnees.meta.nb_lignes_source} lignes en base`
        : r.survol ? '↓ Relâchez pour importer' : peutImporter ? 'Cliquer ou glisser un fichier' : 'Lecture seule'),
      peutImporter && h('div', { class: 'slot-actions' },
        h('button', { type: 'button', class: 'slot-mini-btn slot-mini-btn-primary', disabled: occupe(r),
          onclick: (e) => { e.stopPropagation(); choisirFichier(EXTENSIONS, importer) } },
        occupe(r) ? 'Chargement…' : aDesDonnees(r) ? 'Remplacer' : '+ Charger'))),
    r.erreur && h('div', { class: 'slot-error', title: r.erreur }, r.erreur.length > 60 ? `${r.erreur.slice(0, 60)}…` : r.erreur))
  }))
}

function panneauVide(r, libelle) {
  const peutImporter = aPermission('upload_reports')
  return h('div', { class: `empty-panel ${r.survol ? 'empty-panel-drag' : ''}`, ...zoneDepot(r, peutImporter, r.importer) },
    h('div', { class: 'empty-panel-inner' },
      h('div', { class: 'empty-panel-icon' }, r.survol ? '📥' : '📄'),
      h('h3', null, r.survol ? `Relâchez pour importer ${libelle}` : `Aucun fichier ${libelle} chargé`),
      peutImporter && h('p', null, 'Glissez-déposez votre fichier ici, ou :'),
      peutImporter && h('button', { type: 'button', class: 'btn-primary', disabled: occupe(r),
        onclick: () => choisirFichier(EXTENSIONS, r.importer) }, occupe(r) ? 'Chargement…' : 'Choisir un fichier')))
}

// ---------------------------------------------------------------- Tableaux

const seuils = (v, ...paliers) => {
  if (v === null || v === undefined) return ''
  for (const [mini, classe] of paliers) if (v >= mini) return classe
  return 'perf-red'
}
const couleurPerf = (v) => seuils(v, [80, 'perf-blue'], [70, 'perf-green'], [60, 'perf-yellow'])
const couleurObjectif = (objectif) => (v) => seuils(v, [100, 'perf-blue'], [objectif, 'perf-green'], [objectif - 15, 'perf-yellow'])
const couleurDeclenche = (v) => seuils(v, [30, 'perf-green'], [20, 'perf-yellow'])
const couleurTransfo = (v) => seuils(v, [70, 'perf-blue'], [50, 'perf-green'])

const taux = (lire, couleur = couleurPerf) => (ligne) => {
  const v = lire(ligne)
  return h('td', { class: `perf-cell ${couleur(v)}` }, pctFr(v))
}
/** `masquerZero` : 'toujours', ou 'lignes' (le zéro reste affiché dans les totaux). */
const compte = (lire, masquerZero) => (ligne, estTotal) => {
  const v = lire(ligne)
  return h('td', null, v === 0 && (masquerZero === 'toujours' || (masquerZero === 'lignes' && !estTotal)) ? '' : v ?? '')
}

function filtrer(agents, recherche) {
  const q = recherche.trim().toLowerCase()
  if (!q) return agents
  return agents.map((a) => (a.chargé?.toLowerCase().includes(q) ? a
    : { ...a, departements: a.departements.filter((d) => String(d.departement ?? '').toLowerCase().includes(q)) }))
    .filter((a) => a.departements.length)
}

/** Tableau par chargé d'affaires et département : `cellules` décrit les colonnes. */
function tableau({ agents, total, cellules, entetes, classe = '', colonnes, recherche }) {
  const ligne = (donnees, estTotal) => cellules.map((c) => c(donnees, estTotal))
  return h('div', { class: 'table-wrap' }, h('table', { class: `mig-table ${classe}` },
    colonnes && h('colgroup', null, colonnes.map((c) => h('col', { class: c }))),
    h('thead', null,
      h('tr', null, h('th', { rowspan: 2 }, "Chargée d'affaire"), h('th', { rowspan: 2 }, 'dpts'),
        entetes.map(([titre, groupe, cols]) => h('th', { colspan: cols.length, class: groupe }, titre))),
      h('tr', null, entetes.map(([, groupe, cols]) => cols.map((c) => h('th', { class: groupe }, c))))),
    h('tbody', null,
      filtrer(agents, recherche).map((a) => [
        a.departements.map((d, i) => h('tr', null,
          i === 0 && h('td', { class: 'agent-cell', rowspan: a.departements.length }, a.chargé),
          h('td', null, d.departement ?? '—'), ligne(d, false))),
        h('tr', { class: 'total-row' }, h('td', { class: 'agent-cell' }, `Total ${(a.chargé || '').split(' ')[0]}`), h('td'), ligne(a.total, true)),
      ]),
      h('tr', { class: 'grand-total' }, h('td', { class: 'agent-cell' }, 'Total général'), h('td'), ligne(total, true)))))
}

const carte = (libelle, contenu, note) => h('div', { class: 'summary-card' },
  h('div', { class: 'label' }, libelle), h('div', { class: 'value' }, contenu), note && h('div', { class: 'summary-note' }, note))
const carteLignes = (meta, texte) => carte('Lignes analysées', meta.nb_lignes_filtrees ?? meta.nb_lignes_source,
  meta.nb_lignes_filtrees != null && meta.nb_lignes_filtrees !== meta.nb_lignes_source && texte(meta.nb_lignes_source))
const legende = (...items) => h('div', { class: 'legend' }, items.map((i) => (typeof i === 'string' ? h('span', null, i)
  : h('span', null, h('span', { class: `swatch ${i[0]}` }), ` ${i[1]}`))))
const LEGENDE_PERF = [['perf-red', '< 60%'], ['perf-yellow', '60–70%'], ['perf-green', '70–80%'], ['perf-blue', '≥ 80%']]

const champFiltre = (etat) => h('input', { type: 'text', class: 'suivi-filtre', placeholder: 'Filtrer par agent ou département…',
  'aria-label': 'Filtrer par agent ou département', value: etat.recherche, oninput: (e) => etat.changer({ recherche: e.target.value }) })

function vueMigration({ agents, total_general: total, meta }, etat) {
  const horsAnnul = total.global_hors_annulation
  const disponible = horsAnnul.perf_brute !== null || horsAnnul.perf_projetee !== null
  const afficher = etat.horsAnnulation && disponible
  return [
    h('div', { class: 'summary-bar' },
      carte('CR MIGRATION', meta.nb_lignes_migration), carte('Lignes source', meta.nb_lignes_source),
      carte('Semaine ISO', meta.semaine_courante ? `S${meta.semaine_courante} / ${meta.annee_courante}` : '—'),
      carte('Perf brute globale', pctFr(total.global_m07.perf_brute)), carte('Perf projetée', pctFr(total.global_m07.perf_projetee))),
    h('div', { class: 'suivi-outils' }, champFiltre(etat),
      disponible ? h('button', { type: 'button', class: afficher ? 'btn-secondary' : 'btn-primary',
        onclick: () => etat.changer({ horsAnnulation: !etat.horsAnnulation }) },
      afficher ? '− Masquer « hors annulation »' : '+ Afficher « hors annulation »')
        : h('span', { class: 'suivi-note' }, '(Colonne STTT_TECNOW absente — bloc « hors annulation » indisponible)')),
    tableau({ agents, total, recherche: etat.recherche,
      entetes: [['Global M07', 'group-global', ['Nombre CR', 'Perf brute', 'Perf projetée']],
        ...(afficher ? [['Global hors annulation', 'group-global-ha', ['Perf brute', 'Perf projetée']]] : []),
        ['Semaine en cours', 'group-semaine', ['Nombre CR', 'Perf brute', 'Perf projetée']]],
      cellules: [compte((x) => x.global_m07.nombre_cr), taux((x) => x.global_m07.perf_brute), taux((x) => x.global_m07.perf_projetee),
        ...(afficher ? [taux((x) => x.global_hors_annulation.perf_brute), taux((x) => x.global_hors_annulation.perf_projetee)] : []),
        compte((x) => x.semaine_en_cours.nombre_cr, 'lignes'), taux((x) => x.semaine_en_cours.perf_brute), taux((x) => x.semaine_en_cours.perf_projetee)] }),
    legende(...LEGENDE_PERF),
  ]
}

function vueP1({ agents, total_general: total, meta }, etat) {
  return [
    h('div', { class: 'summary-bar' }, carteLignes(meta, (n) => `sur ${n} (filtre date)`),
      carte('Semaine en cours', meta.semaine_en_cours ? `S${meta.semaine_en_cours}${meta.annee_courante ? ` / ${meta.annee_courante}` : ''}` : '—'),
      carte('Perf P1 brute', pctFr(total.global_m07.perf_brute)), carte('Perf P1 projetée', pctFr(total.global_m07.perf_projetee))),
    h('div', { class: 'suivi-outils' }, champFiltre(etat)),
    tableau({ agents, total, recherche: etat.recherche,
      entetes: [['Global M07', 'group-global', ['Nombre CR', 'Perf P1 Brut', 'Perf P1 projetée']],
        ['Semaine en cours', 'group-semaine', ['Nombre CR', 'Perf P1 Brut', 'Perf P1 projetée']]],
      cellules: [compte((x) => x.global_m07.nombre_cr), taux((x) => x.global_m07.perf_brute), taux((x) => x.global_m07.perf_projetee),
        compte((x) => x.semaine_en_cours.nombre_cr, 'lignes'), taux((x) => x.semaine_en_cours.perf_brute), taux((x) => x.semaine_en_cours.perf_projetee)] }),
    legende(...LEGENDE_PERF),
  ]
}

function vueBte({ bte, btw, meta }, etat) {
  const bloc = (nom, donnees, objectif, fond) => h('div', { class: 'bte-card' },
    h('div', { class: 'bte-card-header' }, h('h3', null, `Performance ${nom}`),
      h('span', { class: 'bte-badge', style: `background:${fond}` }, `Objectif ${objectif}%`)),
    tableau({ agents: donnees.agents, total: donnees.total_general, recherche: etat.recherche, classe: 'bte-table',
      colonnes: ['col-charge', 'col-dpt', 'col-num', 'col-perf', 'col-num', 'col-perf'],
      entetes: [['Global M07', 'group-global', ['Nombre CR', `Perf ${nom} global`]], ['Semaine', 'group-semaine', ['Nombre CR', `Perf ${nom}`]]],
      cellules: [compte((x) => x.global_mois.nombre_cr, 'lignes'), taux((x) => x.global_mois.perf, couleurObjectif(objectif)),
        compte((x) => x.semaine.nombre_cr, 'lignes'), taux((x) => x.semaine.perf, couleurObjectif(objectif))] }))
  const objBte = meta.objectif_bte ?? 75
  const objBtw = meta.objectif_btw ?? 85
  return [
    h('div', { class: 'summary-bar' }, carteLignes(meta, (n) => `sur ${n} (filtre date)`),
      carte('Semaine en cours', meta.semaine_en_cours || '—'),
      carte('Perf BTE globale', pctFr(bte.total_general.global_mois.perf), `objectif ${objBte}%`),
      carte('Perf BTW globale', pctFr(btw.total_general.global_mois.perf), `objectif ${objBtw}%`)),
    h('div', { class: 'suivi-outils' }, champFiltre(etat)),
    h('div', { class: 'bte-grid' }, bloc('BTE', bte, objBte, '#dc2626'), bloc('BTW', btw, objBtw, '#16a34a')),
    legende(['perf-red', '< objectif − 15'], ['perf-yellow', "proche de l'objectif"], ['perf-green', '≥ objectif'], ['perf-blue', '100%']),
  ]
}

function vueWsf({ agents, total_general: total, meta }, etat) {
  const colonnes = ['Nombre déclenché', 'Taux déclenché', 'Nombre Transfo', 'Taux Transformation']
  const cellules = (bloc) => [compte((x) => x[bloc].nombre_declenche, 'toujours'), taux((x) => x[bloc].taux_declenche, couleurDeclenche),
    compte((x) => x[bloc].nombre_transfo, 'toujours'), taux((x) => x[bloc].taux_transfo, couleurTransfo)]
  return [
    h('div', { class: 'summary-bar' }, carteLignes(meta, (n) => `WSF sur ${n}`),
      carte('Semaine en cours', meta.semaine_en_cours ? `S${meta.semaine_en_cours}` : '—'),
      carte('Taux déclenché', pctFr(total.global_mois.taux_declenche)), carte('Taux transformation', pctFr(total.global_mois.taux_transfo))),
    h('div', { class: 'suivi-outils' }, champFiltre(etat)),
    tableau({ agents, total, recherche: etat.recherche, classe: 'wsf-table',
      entetes: [['Mois 07', 'group-global', colonnes], ['Semaine', 'group-semaine', colonnes]],
      cellules: [...cellules('global_mois'), ...cellules('semaine')] }),
    legende('Taux déclenché :', ['perf-red', '< 20%'], ['perf-yellow', '20–30%'], ['perf-green', '≥ 30%'],
      'Taux transformation :', ['perf-red', '< 50%'], ['perf-green', '50–70%'], ['perf-blue', '≥ 70%']),
  ]
}

const VUES = { mig: ['Mig', vueMigration], p1: ['P1', vueP1], bte: ['Bte', vueBte], wsf: ['Wsf', vueWsf] }

export function pageSuivi(type, rapport) {
  const etat = creerEtat({ recherche: '', horsAnnulation: false })
  const [libelle, vue] = VUES[type]
  return () => h('div', { cle: `suivi-${type}`, 'aria-busy': occupe(rapport) ? 'true' : 'false' },
    rapport.erreur && h('div', { class: 'upload-error', role: 'alert' }, rapport.erreur),
    aDesDonnees(rapport) ? vue(rapport.donnees, etat) : panneauVide(rapport, libelle))
}
