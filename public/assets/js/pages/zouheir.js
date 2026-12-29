// Données Zouheir : import des fichiers mensuels, registre des sources, consultation.
import { choisirFichier, creerEtat, h } from '../dom.js'
import { adresse, aPermission, json } from '../api.js'
import { compresser, echantillon } from '../envoi.js'
import { dateHeure, entierFr, moisFr } from '../formats.js'
import { accesApi } from './zouheir-api.js'
import { tableauDonnees } from './zouheir-donnees.js'

const MOIS_VALIDE = /^\d{4}-(0[1-9]|1[0-2])$/
const EXTENSIONS = '.xlsx,.xls,.xlsm,.csv'
/** Fichiers sans date : le mois est demandé avant l'import. */
const TYPES = {
  prime_gem_nok: ['Prime — GEM NOK (mois manuel)', 'GEM NOK reconnu. Ce fichier ne contient pas de date : sélectionnez son mois ci-dessus avant de confirmer.'],
  prime_p1_p2: ['Prime — P1/P2 sans « Début planifié » (mois manuel)', 'Sélectionnez le mois du fichier ci-dessus avant de confirmer.'],
  penalites: ['Pénalités — Conducteur et Chef d’équipe (mois manuel)', 'Fichier Pénalités reconnu. Il ne contient pas de date : sélectionnez son mois ci-dessus avant de confirmer.'],
  taux_declenche: ['Responsable de zone — Taux déclenché (mois manuel)', 'Fichier « Taux déclenché » reconnu. Il ne contient pas de date : sélectionnez son mois ci-dessus avant de confirmer.'],
}
const FAMILLES = { all: 'Toutes', zouhir: 'Historiques (9)', prime_extra: 'Prime (2)', chef: 'Pénalités, Absence technicien et Responsable de zone (4)',
  archive: 'Stockage seul (hors calcul)', custom: 'Fichiers libres (table dédiée)' }
const origine = (s) => ({
  custom: `Fichier libre · table ${s.table_name}`, archive: 'Stockage seul · hors calcul', prime_extra: 'Prime',
  chef: { penalites: 'Pénalités (Conducteur et Chef d’équipe)', absence_technicien: 'Absence technicien (Prime Conducteur)' }[s.slot] || 'Responsable de zone',
}[s.category] || 'Source historique')

const formulaire = (champs) => {
  const f = new FormData()
  for (const [k, v] of Object.entries(champs)) if (v) f.append(k, v)
  return { method: 'POST', body: f }
}

export async function copier(texte) {
  try { await navigator.clipboard.writeText(texte); return true }
  catch { window.prompt('Copiez cette URL :', texte); return false }
}
export const urlApi = (slot) => location.origin + adresse(`/api/integrations/zouhir/${slot}`)

export function pageZouheir() {
  const etat = creerEtat({
    sources: [], sourcesChargement: true, historique: [], historiqueOuvert: false,
    envoi: false, erreur: null, resultat: null, type: 'auto', mois: '', attente: null, typeDetecte: false, survol: false,
    recherche: '', famille: 'all', statut: 'all', moisFiltre: '', deplie: {}, tousMois: {},
    api: null, copiee: '', donnees: null,
    libreOuvert: false, libreNom: '', libreMois: '', libreFichier: null, libreResultat: null,
  })
  const peutImporter = aPermission('upload_reports')
  const estAdmin = aPermission('manage_users')

  const chargerSources = async () => {
    etat.changer({ sourcesChargement: true })
    try {
      const integrees = await json('/api/zouhir/slots')
      // Liste des fichiers libres indisponible : on garde les sources intégrées.
      const libres = await json('/api/custom-sources').catch(() => [])
      etat.changer({ sources: [...integrees, ...libres.map((s) => ({ ...s, months: [] }))] })
    } catch (e) { etat.changer({ erreur: e.message }) }
    finally { etat.changer({ sourcesChargement: false }) }
  }
  // Le journal est secondaire : son échec ne doit pas masquer un import réussi.
  const chargerHistorique = () => json('/api/zouhir/import-history?limit=30').then((historique) => etat.changer({ historique })).catch(() => {})
  chargerSources()
  chargerHistorique()

  // ---------------------------------------------------------------- Import

  const oublierDetection = () => { if (etat.typeDetecte) etat.changer({ type: 'auto', mois: '', typeDetecte: false }) }

  const importer = async (fichier, slot, period) => {
    etat.changer({ envoi: true, erreur: null, resultat: null })
    try {
      const resultat = await json('/api/zouhir/import', formulaire({ file: await compresser(fichier), slot, period }))
      etat.changer({ resultat, attente: null })
      oublierDetection()
      await Promise.all([chargerSources(), chargerHistorique()])
    } catch (e) { etat.changer({ erreur: e.message }) }
    finally { etat.changer({ envoi: false }) }
  }
  const importerAvecMois = (fichier) => {
    if (!MOIS_VALIDE.test(etat.mois)) { etat.changer({ attente: fichier, erreur: null }); return }
    const existe = etat.sources.find((s) => s.slot === etat.type)?.periods?.includes(etat.mois)
    if (existe && !window.confirm(`Le mois ${moisFr(etat.mois)} sera remplacé pour cette source uniquement. Continuer ?`)) return
    importer(fichier, etat.type, etat.mois)
  }
  /** Mode automatique : le serveur reconnaît le fichier par son contenu. */
  const recevoirFichier = async (fichier) => {
    if (!fichier || etat.envoi) return
    etat.changer({ erreur: null })
    if (etat.type !== 'auto') { importerAvecMois(fichier); return }
    etat.changer({ envoi: true })
    const reconnu = await echantillon(fichier).then((file) => json('/api/zouhir/detect', formulaire({ file }))).catch(() => null)
    etat.changer({ envoi: false })
    if (reconnu?.requires_month) etat.changer({ type: reconnu.slot, typeDetecte: true, attente: fichier })
    else importer(fichier)
  }

  const carteImport = () => h('section', { class: 'zh4-import-card', 'aria-label': 'Importer un fichier', cle: 'import' },
    h('div', { class: 'zh4-section-top' }, h('div', null, h('h3', null, 'Importer un fichier'),
      h('p', null, 'Fichiers reconnus automatiquement. Pour les fichiers sans date, le mois est demandé avant l’import.')),
    h('span', { class: 'zh4-tag' }, 'Aucune purge automatique')),
    h('div', { class: 'zh4-import-fields' },
      h('label', null, 'Type de fichier',
        h('select', { value: etat.type, disabled: etat.envoi, onchange: (e) => etat.changer({ type: e.target.value, mois: '', attente: null, typeDetecte: false, erreur: null }) },
          h('option', { value: 'auto' }, 'Détection automatique (mois demandé si le fichier n’a pas de date)'),
          !(etat.type in TYPES) && etat.type !== 'auto' && h('option', { value: etat.type }, etat.sources.find((s) => s.slot === etat.type)?.label || etat.type),
          Object.entries(TYPES).map(([v, [libelle]]) => h('option', { value: v }, libelle)))),
      etat.type !== 'auto' && h('label', null, 'Mois à remplacer',
        h('input', { type: 'month', value: etat.mois, disabled: etat.envoi, placeholder: 'AAAA-MM', oninput: (e) => etat.changer({ mois: e.target.value }) }))),
    h('div', { class: `zh4-upload ${etat.survol ? 'zh4-upload--drag' : ''}`,
      ondragover: (e) => { e.preventDefault(); if (!etat.envoi && !etat.survol) etat.changer({ survol: true }) },
      ondragleave: (e) => { if (!e.currentTarget.contains(e.relatedTarget)) etat.changer({ survol: false }) },
      ondrop: (e) => { e.preventDefault(); etat.changer({ survol: false }); recevoirFichier(e.dataTransfer?.files?.[0]) } },
    h('div', { class: 'zh4-upload-symbol', 'aria-hidden': 'true' }, '⇧'),
    h('div', { class: 'zh4-upload-text' }, h('strong', null, etat.envoi ? 'Import en cours…' : 'Ajouter ou remplacer des données mensuelles'),
      h('span', null, 'Excel ou CSV · les mois absents du fichier sont préservés.')),
    h('button', { type: 'button', class: 'btn-primary', disabled: etat.envoi, onclick: () => choisirFichier(EXTENSIONS, recevoirFichier) },
      etat.envoi ? 'Traitement…' : 'Choisir un fichier')),
    etat.attente && etat.type !== 'auto' && h('div', { class: 'zh4-pending-file', role: 'status' },
      h('div', null, h('strong', null, `Fichier prêt : ${etat.attente.name}`),
        h('p', null, TYPES[etat.type]?.[1] || 'Ce fichier ne contient pas de date : sélectionnez son mois ci-dessus avant de confirmer.')),
      h('div', { class: 'zh4-pending-actions' },
        h('button', { type: 'button', class: 'btn-primary', disabled: etat.envoi || !MOIS_VALIDE.test(etat.mois), onclick: () => importerAvecMois(etat.attente) },
          etat.envoi ? 'Import en cours…' : `Importer ${MOIS_VALIDE.test(etat.mois) ? moisFr(etat.mois) : 'ce mois'}`),
        h('button', { type: 'button', class: 'btn-secondary', disabled: etat.envoi, onclick: () => { etat.changer({ attente: null }); oublierDetection() } }, 'Annuler'))),
    etat.resultat && !etat.erreur && !etat.attente && resumeImport(etat.resultat))

  const resumeImport = (r) => h('div', { class: 'zh4-success', role: 'status' },
    h('strong', null, `✓ Import terminé : ${r.label}`),
    h('span', null, `${entierFr(r.rows_imported)} lignes enregistrées / ${entierFr(r.nb_rows_source)} lues.`),
    h('span', null, `Mois importés : ${r.periods_imported?.map(moisFr).join(', ') || '—'}.`),
    r.periods_replaced?.length > 0 && h('span', null, `Mois remplacés : ${r.periods_replaced.map(moisFr).join(', ')} (${entierFr(r.rows_replaced)} anciennes lignes).`),
    r.rows_ignored_undated > 0 && h('span', null, `Attention : ${entierFr(r.rows_ignored_undated)} lignes sans date exploitable ignorées.`),
    h('span', null, 'Tous les autres mois ont été conservés.'))

  // ---------------------------------------------------------------- Fichiers libres

  const importerLibre = async (e) => {
    e.preventDefault()
    if (!etat.libreFichier) return
    etat.changer({ envoi: true, erreur: null })
    try {
      const libreResultat = await json('/api/custom-sources/import', formulaire({
        file: await compresser(etat.libreFichier), label: etat.libreNom.trim(), period: etat.libreMois }))
      etat.changer({ libreResultat, libreFichier: null, libreNom: '', libreMois: '' })
      await chargerSources()
    } catch (err) { etat.changer({ erreur: err.message }) }
    finally { etat.changer({ envoi: false }) }
  }
  const supprimerLibre = async (s) => {
    if (!window.confirm(`Supprimer « ${s.label} » et sa table SQL ${s.table_name} ?`)) return
    try { await json(`/api/custom-sources/${encodeURIComponent(s.slot)}`, { method: 'DELETE' }); await chargerSources() }
    catch (e) { etat.changer({ erreur: e.message }) }
  }

  const carteLibre = () => {
    const r = etat.libreResultat
    return h('section', { class: 'zh4-import-card', 'aria-label': 'Importer un fichier libre', cle: 'libre' },
      h('div', { class: 'zh4-section-top' },
        h('div', null, h('h3', null, 'Nouveau fichier (hors des sources connues)'),
          h('p', null, 'Le fichier est stocké dans ', h('strong', null, 'sa propre table SQL'), ', créée automatiquement. Il n’entre dans aucun calcul et peut ensuite être publié colonne par colonne dans l’API.')),
        h('button', { type: 'button', class: 'btn-secondary', onclick: () => etat.changer({ libreOuvert: !etat.libreOuvert }) },
          etat.libreOuvert ? 'Fermer' : '+ Importer un nouveau fichier')),
      etat.libreOuvert && h('form', { class: 'zh4-import-fields', onsubmit: importerLibre },
        h('label', null, h('span', null, 'Nom de la source ', h('span', { class: 'field-hint' }, '(facultatif)')),
          h('input', { type: 'text', value: etat.libreNom, maxlength: 160, placeholder: 'Ex. Taux de report hebdo', oninput: (e) => etat.changer({ libreNom: e.target.value }) })),
        h('label', null, h('span', null, 'Mois forcé ', h('span', { class: 'field-hint' }, '(si le fichier n’a pas de cohorte)')),
          h('input', { type: 'month', value: etat.libreMois, placeholder: 'AAAA-MM', oninput: (e) => etat.changer({ libreMois: e.target.value }) })),
        h('label', null, 'Fichier',
          h('button', { type: 'button', class: 'btn-secondary', onclick: () => choisirFichier(EXTENSIONS, (libreFichier) => etat.changer({ libreFichier })) },
            etat.libreFichier ? etat.libreFichier.name : 'Choisir un fichier')),
        h('button', { type: 'submit', class: 'btn-primary', disabled: !etat.libreFichier || etat.envoi }, etat.envoi ? 'Import…' : 'Importer et créer la table')),
      r && h('div', { class: 'zh4-success', role: 'status' }, h('strong', null, r.label),
        h('span', null, r.created ? `Nouvelle table SQL créée : ${r.table_name}.` : `Source existante mise à jour (${r.table_name}).`),
        h('span', null, `${entierFr(r.rows_imported)} lignes enregistrées${r.rows_replaced ? `, ${entierFr(r.rows_replaced)} remplacées` : ''}.`),
        h('span', null, `Mois détectés : ${r.periods?.length ? r.periods.map(moisFr).join(', ') : 'aucun (fichier sans cohorte)'}.`),
        h('button', { type: 'button', class: 'btn-link', onclick: () => etat.changer({ libreResultat: null }) }, 'Fermer')))
  }

  // ---------------------------------------------------------------- Registre

  const ouvrirDonnees = (s, mois) => etat.changer({ donnees: tableauDonnees(s, mois, () => etat.changer({ donnees: null })) })

  const lien = (texte, onclick, principal, attributs) => h('button', { type: 'button', class: `zh4-text-button ${principal ? 'zh4-text-button--primary' : ''}`, onclick, ...attributs }, texte)

  function ligneSource(s) {
    const remplie = s.nb_rows > 0
    const ouverte = !!etat.deplie[s.slot]
    const mois = (s.months || []).filter((m) => !etat.moisFiltre || m.period === etat.moisFiltre)
    const visibles = etat.tousMois[s.slot] ? mois : mois.slice(0, 4)
    return [
      h('tr', { cle: s.slot, class: ouverte ? 'zh4-active-row' : '' },
        h('td', null, h('strong', null, s.label), h('small', null, origine(s))),
        h('td', null, h('span', { class: `zh4-status ${remplie ? 'zh4-status--ok' : 'zh4-status--empty'}` }, h('span', { class: 'zh4-status-dot' }), remplie ? 'Disponible' : 'À importer')),
        h('td', { class: 'zh4-tabular' }, remplie ? entierFr(s.nb_rows) : '—'),
        h('td', { class: 'zh4-tabular' }, s.periods?.length ? [h('span', { class: 'zh4-latest-month' }, moisFr(s.periods[0])),
          s.periods.length > 1 && h('small', null, `+ ${s.periods.length - 1} autre${s.periods.length > 2 ? 's' : ''}`)] : '—'),
        h('td', { class: 'zh4-muted' }, dateHeure(s.last_import)),
        h('td', null,
          h('div', { class: 'zh4-row-actions' }, remplie ? [
            s.months?.length > 0 && lien(ouverte ? 'Masquer' : 'Voir les mois', () => etat.changer({ deplie: { ...etat.deplie, [s.slot]: !ouverte } }), false, { 'aria-expanded': ouverte ? 'true' : 'false' }),
            s.category !== 'custom' && lien('Données →', () => ouvrirDonnees(s, etat.moisFiltre || s.periods?.[0] || ''), true),
          ] : h('span', { class: 'zh4-muted' }, 'En attente')),
          h('div', { class: 'zh4-row-actions zh4-row-actions--api' },
            lien(etat.copiee === s.slot ? '✓ URL copiée' : 'Copier URL API', async () => { if (await copier(urlApi(s.slot))) etat.changer({ copiee: s.slot }) }),
            estAdmin && lien(etat.api?.slot === s.slot ? 'Fermer API' : 'Publier l’API sans clé',
              () => etat.changer({ api: etat.api?.slot === s.slot ? null : { slot: s.slot, vue: accesApi(s, () => etat.changer({ api: null })) } }), true),
            estAdmin && s.category === 'custom' && lien('Supprimer', () => supprimerLibre(s))))),
      ouverte && h('tr', { class: 'zh4-expanded', cle: `${s.slot}-mois` }, h('td', { colspan: 6 }, h('div', { class: 'zh4-months-panel' },
        h('div', { class: 'zh4-months-title' }, h('strong', null, `${s.label} · ${mois.length} mois`), h('span', null, 'Remplacer un mois ne touche pas aux autres.')),
        visibles.map((m) => h('div', { class: 'zh4-month-line' }, h('strong', null, moisFr(m.period)), h('span', null, `${entierFr(m.nb_rows)} lignes`),
          h('span', { class: 'zh4-muted', title: m.file_name || '' }, dateHeure(m.last_import)), lien('Voir →', () => ouvrirDonnees(s, m.period), true))),
        mois.length > 4 && h('button', { type: 'button', class: 'zh4-more', onclick: () => etat.changer({ tousMois: { ...etat.tousMois, [s.slot]: !etat.tousMois[s.slot] } }) },
          etat.tousMois[s.slot] ? 'Afficher moins' : `Afficher les ${mois.length} mois`)))),
    ]
  }

  function registre(tousLesMois) {
    const q = etat.recherche.toLocaleLowerCase('fr-FR').trim()
    const visibles = etat.sources.filter((s) => `${s.label} ${s.description || ''}`.toLocaleLowerCase('fr-FR').includes(q)
      && (etat.famille === 'all' || s.category === etat.famille) && (etat.statut === 'all' || (etat.statut === 'loaded') === (s.nb_rows > 0))
      && (!etat.moisFiltre || s.periods?.includes(etat.moisFiltre)))
    const liste = (libelle, cle, options) => h('label', null, libelle, h('select', { value: etat[cle], onchange: (e) => etat.changer({ [cle]: e.target.value }) },
      options.map(([v, t]) => h('option', { value: v }, t))))
    return h('section', { class: 'zh4-register', 'aria-label': 'Suivi des sources mensuelles', cle: 'registre' },
      h('div', { class: 'zh4-section-top' }, h('div', null, h('h3', null, 'Registre des sources'), h('p', null, 'Une ligne par fichier, avec l’historique mensuel accessible à la demande.')),
        h('button', { type: 'button', class: 'btn-secondary', onclick: chargerSources, disabled: etat.sourcesChargement }, etat.sourcesChargement ? 'Actualisation…' : '↻ Actualiser')),
      h('div', { class: 'zh4-filters' },
        h('label', { class: 'zh4-search' }, 'Rechercher une source', h('input', { type: 'search', placeholder: 'Nom du fichier ou indicateur…', value: etat.recherche,
          oninput: (e) => etat.changer({ recherche: e.target.value }) })),
        liste('Famille', 'famille', Object.entries(FAMILLES)), liste('Statut', 'statut', [['all', 'Tous'], ['loaded', 'Importés'], ['empty', 'À importer']]),
        liste('Mois', 'moisFiltre', [['', 'Tous les mois'], ...tousLesMois.map((m) => [m, moisFr(m)])])),
      h('p', { class: 'zh4-result-count' }, `${visibles.length} source${visibles.length !== 1 ? 's' : ''} affichée${visibles.length !== 1 ? 's' : ''}`),
      h('div', { class: 'zh4-table-scroll' }, h('table', { class: 'zh4-table' },
        h('thead', null, h('tr', null, ['Source / fichier', 'État', 'Lignes', 'Mois', 'Dernier import', 'Actions'].map((t) => h('th', null, t)))),
        h('tbody', null, visibles.map(ligneSource),
          !visibles.length && h('tr', null, h('td', { colspan: 6, class: 'zh4-no-data' }, etat.sourcesChargement ? 'Chargement…' : 'Aucune source pour ces filtres.'))))),
      etat.api?.vue(),
      h('div', { class: 'zh4-history-heading' },
        h('button', { type: 'button', class: 'zh4-history-button', 'aria-expanded': etat.historiqueOuvert ? 'true' : 'false', onclick: () => etat.changer({ historiqueOuvert: !etat.historiqueOuvert }) },
          `${etat.historiqueOuvert ? '▾' : '▸'} Derniers imports ${etat.historique.length ? `(${etat.historique.length})` : ''}`),
        h('span', null, 'Journal compact : anciens mois conservés, réimports traçables')),
      etat.historiqueOuvert && h('div', { class: 'zh4-history-list' }, !etat.historique.length && h('p', null, 'Aucun import enregistré.'),
        etat.historique.map((x) => h('div', { class: 'zh4-history-entry', title: x.error || null },
          h('span', { class: x.error ? 'zh4-history-error' : 'zh4-history-ok' }, x.error ? 'Échec' : 'Terminé'),
          h('strong', null, etat.sources.find((s) => s.slot === x.slot)?.label || x.slot), h('span', { title: x.file_name }, x.file_name),
          h('span', null, dateHeure(x.imported_at)), h('span', null, `${entierFr(x.nb_rows_new)} lignes`)))))
  }

  return () => {
    // Les sources « stockage seul » et les fichiers libres n'entrent dans aucun calcul.
    const calculees = etat.sources.filter((s) => s.category !== 'archive' && s.category !== 'custom')
    const tousLesMois = [...new Set(etat.sources.flatMap((s) => s.periods || []))].sort().reverse()
    const chiffre = (valeur, libelle, total) => h('span', null, h('strong', null, valeur, total && h('small', null, ` / ${total}`)), libelle)
    return h('div', { class: 'zh4', cle: 'zouheir' },
      h('div', { class: 'cond-header zh4-header' },
        h('div', null, h('p', { class: 'cond-header-sub' }, 'Point d’import unique. ', h('strong', null, 'Chaque mois est conservé.'),
          ' Un réimport remplace exclusivement le même mois de la même source, sans effacer les autres périodes.')),
        h('div', { class: 'zh4-summary', 'aria-label': 'Résumé des imports' },
          chiffre(calculees.filter((s) => s.nb_rows > 0).length, 'sources disponibles', calculees.length || null), chiffre(tousLesMois.length, 'mois enregistrés'),
          chiffre(entierFr(etat.sources.reduce((n, s) => n + (s.nb_rows || 0), 0)), 'lignes en base'))),
      peutImporter && carteImport(),
      etat.erreur && h('div', { role: 'alert', class: 'upload-error', cle: 'erreur' }, etat.erreur, ' ', h('button', { type: 'button', class: 'btn-link', onclick: () => etat.changer({ erreur: null }) }, 'Fermer')),
      estAdmin && carteLibre(),
      etat.donnees ? h('div', { class: 'zh4-data-view', cle: 'donnees' }, etat.donnees()) : registre(tousLesMois))
  }
}
