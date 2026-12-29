// Prime Chef d'équipe : tableau et graphiques des motifs.
import { creerEtat, h } from '../dom.js'
import { deptCode } from '../departements.js'
import { pct, pluriel } from '../formats.js'
import { panneauBaremes } from '../composants/baremes.js'
import { selection } from '../composants/selection.js'
import { actions, attente, choixMois, colonnes, creerPrime, entete, erreurPrime, etatSources, lignes, messages, td, th } from '../composants/prime-commun.js'

const num = (v) => (v == null ? '' : Number(v).toFixed(2))
const val = (v, unite) => (unite === 'pct' ? pct(v) : num(v))
const REPRIS = { title: 'Valeur reprise de la Prime Conducteur' }
const TITRES_MOTIFS = ['Nombre d’échec', 'Résultat', 'KPI Point MIN', 'KPI Point MAX', 'Pondération', 'Bonus Atteint (%)', 'Montant']

const somme = (g, centre) => h('tr', { class: 'chef-sum' }, td(centre ? 'chef-center' : '', g.somme_label, { colspan: 7 }),
  td('', pct(g.ponderation)), h('td'), td('', num(g.montant)))
const enteteMotifs = (categorie) => h('tr', { class: 'chef-motif-head' }, categorie, th('', 'Motif d’échec', { colspan: 3 }), TITRES_MOTIFS.map((t) => th('', t)))
const lignesMotifs = (bloc) => bloc.rows.map((r) => h('tr', null,
  td('prime-xls-label', r.label, { colspan: 3, title: r.detail?.motifs_fichier?.join(' · ') || r.label }), td('chef-count', r.nombre ?? 0),
  td('prime-xls-result', pct(r.resultat)), td('prime-xls-kpi', pct(r.kpi_min)), td('prime-xls-kpi', pct(r.kpi_max)), td('prime-xls-kpi', pct(r.ponderation)),
  td('prime-xls-bonus', pct(r.bonus)), td('prime-xls-amount', num(r.montant))))
const lignesSimples = (bloc, categorie, hauteur) => bloc.rows.map((r, i) => h('tr', null,
  i === 0 && td('prime-xls-category', lignes(categorie), { rowspan: hauteur }),
  td('prime-xls-label chef-reused', r.label, { colspan: 3, ...(r.reutilise_conducteur ? REPRIS : {}) }), h('td', { class: 'prime-xls-repartition-merged' }),
  td('prime-xls-result', val(r.resultat, r.unite)), td('prime-xls-kpi', val(r.kpi_min, r.unite)), td('prime-xls-kpi', val(r.kpi_max, r.unite)),
  td('prime-xls-weight', pct(r.ponderation)), td('prime-xls-bonus', pct(r.bonus)), td('prime-xls-amount', num(r.montant))))

/** Lignes « Rang 1 » et « Rang 2 et + » : pondération et montant communs au bloc. */
const lignesRang = (bloc, debut, fin) => bloc.rows.map((r, i) => h('tr', null, debut(r, i),
  td('prime-xls-group', `GROUPE ${r.detail.groupe}`), td('prime-xls-repartition', pct(r.repartition)), td('prime-xls-result', pct(r.resultat)),
  td('prime-xls-kpi', pct(r.kpi_min)), td('prime-xls-kpi', pct(r.kpi_max)),
  i === 0 && td('prime-xls-weight prime-xls-merged', pct(bloc.ponderation), { rowspan: bloc.rows.length }),
  td('prime-xls-bonus', pct(r.bonus)),
  i === 0 && td('prime-xls-amount prime-xls-merged', num(bloc.montant), { rowspan: bloc.rows.length }), i === 0 && fin))

function tableauChef(d, g) {
  const [rang1, rang2] = g.racc.blocks
  const secteurs = d.meta.departements?.length ? d.meta.departements.map(deptCode).join(', ') : 'Tous'
  const taille = (cle) => g[cle].blocks[0].rows.length
  const hRacc = rang1.rows.length + rang2.rows.length + 1
  const hMotifs = taille('racc_motifs') + 2
  const hSav = taille('sav') + taille('sav_motifs') + 3
  const hPenalites = taille('penalites') + 1
  return h('div', { class: 'cond-dashboard prime-dashboard prime-excel-shell', cle: 'tableau' }, h('div', { class: 'prime-table-scroll' },
    h('table', { class: 'prime-excel-table chef-table', 'aria-label': `Prime Chef d’équipe secteurs ${secteurs}` },
      colonnes([...'abcdefghijkl'].map((c) => `chef-c-${c}`)),
      h('thead', null,
        h('tr', { class: 'prime-xls-toprow' }, th('prime-xls-sector', `Secteurs : ${secteurs}`, { colspan: 4 }),
          th('prime-xls-head prime-xls-wrap', lignes('Répartitions\ndes RDV'), { rowspan: 2 }),
          th('prime-xls-super', 'Prime (Secteur)', { colspan: 6 }), th('prime-xls-head prime-xls-plafond-title', 'Plafond Prime')),
        h('tr', { class: 'prime-xls-headrow' }, th('prime-xls-head', 'Indicateurs', { colspan: 4 }),
          ['Résultat', 'KPI Point\nMIN', 'KPI Point\nMAX', 'Pondération', 'Bonus\nAtteint (%)', 'Montant'].map((t) => th('prime-xls-head prime-xls-wrap', lignes(t))),
          th('prime-xls-cap', d.plafond))),
      h('tbody', null,
        lignesRang(rang1, (r, i) => [
          i === 0 && td('prime-xls-category', 'RACC', { rowspan: hRacc }),
          i === 0 && td('prime-xls-mainlabel chef-reused', lignes('Performances\ndes RDV\nd’installation\nde Rang 1 (par\ndate de RDV)'), { rowspan: rang1.rows.length, ...REPRIS }),
          i % 3 === 0 && td('prime-xls-bareme chef-reused', lignes(`Barème\n${r.detail.bareme}`), { rowspan: 3 })],
        // La colonne « Plafond » couvre toutes les lignes sauf le total général.
        h('td', { class: 'prime-xls-plafond-body', rowspan: hRacc + hMotifs + hSav + hPenalites })),
        lignesRang(rang2, (r, i) => i === 0 && td('chef-rang2-label', ['Rang 2 et + ', h('span', null, '% Volume RACC // Zone contrat 2023')], { rowspan: rang2.rows.length, colspan: 2 })),
        somme(g.racc),
        enteteMotifs(td('prime-xls-category chef-category-small', lignes('Taux racc graph //\nMotif Ko Crinstall //\n% du taux de chaque motif KO\nsans compter les vides'), { rowspan: hMotifs })),
        lignesMotifs(g.racc_motifs.blocks[0]), somme(g.racc_motifs),
        lignesSimples(g.sav.blocks[0], 'Comparaison\nmainteneur\nfichier', hSav), somme(g.sav),
        enteteMotifs(null), lignesMotifs(g.sav_motifs.blocks[0]), somme(g.sav_motifs),
        lignesSimples(g.penalites.blocks[0], 'Pénalités', hPenalites), somme(g.penalites, true),
        h('tr', { class: 'chef-total' }, td('', 'TOTAL Général', { colspan: 8 }), td('', pct(d.total.ponderation)), h('td'), td('', num(d.total.montant)), td('', num(d.total.prime)))))))
}

/** Barres horizontales : motifs réellement présents, du plus fréquent au plus rare. */
function graphique(cle, titre, sousTitre, bloc, couleur, etat) {
  const motifs = bloc.graphique || []
  if (!motifs.length) return h('section', { class: 'chef-chart' }, h('h3', null, titre), h('p', { class: 'chef-chart-empty' }, 'Aucun motif renseigné pour cette sélection.'))
  const maxi = Math.max(...motifs.map((m) => m.taux || 0))
  return h('section', { class: 'chef-chart', 'aria-label': titre },
    h('div', { class: 'chef-chart-head' }, h('h3', null, titre), h('span', null, `${sousTitre} · ${pluriel(bloc.total_motifs || 0, 'motif')} renseigné${bloc.total_motifs > 1 ? 's' : ''}`)),
    h('ul', { class: 'chef-bars' }, (etat[cle] ? motifs : motifs.slice(0, 12)).map((m) => h('li', { title: m.codes ? `Codes : ${m.codes.join(', ')} · ${m.responsabilite || ''}` : m.motif },
      h('span', { class: `chef-bar-label ${m.motif.startsWith('Code inconnu') ? 'chef-bar-unknown' : ''}` }, m.motif),
      h('span', { class: 'chef-bar-track' }, h('span', { class: 'chef-bar-fill', style: `width:${maxi ? (m.taux / maxi) * 100 : 0}%;background:${couleur}` })),
      h('span', { class: 'chef-bar-value' }, `${pct(m.taux)} `, h('small', null, `(${m.nombre})`))))),
    motifs.length > 12 && h('button', { type: 'button', class: 'btn-link', onclick: () => etat.changer({ [cle]: !etat[cle] }) },
      etat[cle] ? 'Afficher moins' : `Afficher les ${motifs.length} motifs`))
}

function diagnostics(d) {
  const blocs = d.groupes.flatMap((g) => g.blocks)
  const lister = (cle) => blocs.flatMap((b) => (b[cle] || []).map((texte) => ({ titre: b.title, texte })))
  const erreurs = lister('errors')
  if (d.meta.conducteur_erreur) erreurs.unshift({ titre: 'Prime Conducteur', texte: d.meta.conducteur_erreur })
  return messages(lister('warnings'), erreurs, `${erreurs.length} source(s) à vérifier — ces blocs restent à 0 tant qu’elles manquent`, 3)
}

export function pageChef() {
  const p = creerPrime('/api/reports/chef', 'chef_equipe.xlsx')
  const baremes = panneauBaremes('chef', p.actualiser)
  const choix = selection()
  const deplie = creerEtat({ racc: false, sav: false })
  p.actualiser()
  const vue = () => {
    const d = p.donnees
    const g = Object.fromEntries((d?.groupes || []).map((x) => [x.key, x]))
    return h('div', { cle: 'chef', 'aria-busy': p.chargement ? 'true' : 'false' },
      entete('Indicateurs RACC, SAV et pénalités du mois.', 'Certains indicateurs sont repris de la Prime Conducteur (mêmes données, mêmes formules) : le survol de leur libellé l’indique. Pénalités : total de la colonne MONTANT du fichier importé dans Données Zouheir.',
        p.pret() && [h('span', { class: 'cond-count-num' }, num(d.total.prime)), h('span', { class: 'cond-count-lbl' }, ` / ${d.plafond} € de plafond`)]),
      actions(p, 'L’export reprend la mise en page du tableau ci-dessous, avec le détail des motifs en onglets séparés.'),
      choixMois(p), d && baremes(d.meta.period),
      d && choix({ meta: d.meta, appliquee: p.selection, appliquer: p.appliquer, desactive: p.occupe() }),
      attente(p, 'Calcul de la Prime Chef d’équipe…', 'Lecture des sources de Données Zouheir et reprise des indicateurs Conducteur.'),
      erreurPrime(p),
      p.pret() && [etatSources(d.sources, d.meta.period), diagnostics(d), tableauChef(d, g),
        h('div', { class: 'chef-charts', cle: 'graphiques' },
          graphique('racc', 'Motifs KO RACC', 'Taux RACC Graphe · motif KO crinstall', g.racc_motifs.blocks[0], '#2563eb', deplie),
          graphique('sav', 'Motifs de clôture SAV', 'Comparaison Mainteneurs · Cod Cltr Main', g.sav_motifs.blocks[0], '#0d9488', deplie))])
  }
  vue.quitter = p.arreter
  return vue
}
