// Prime Responsable de zone.
import { h } from '../dom.js'
import { deptCode } from '../departements.js'
import { nombre, pct } from '../formats.js'
import { panneauBaremes } from '../composants/baremes.js'
import { selection } from '../composants/selection.js'
import { actions, attente, choixMois, colonnes, creerPrime, entete, erreurPrime, etatSources, lignes, messages, td, th } from '../composants/prime-commun.js'

const num = (v) => nombre(v, 2, 'fr-FR')
const val = (v, unite) => (unite === 'pct' ? pct(v) : num(v))

function ligne(r, i, section, lignesPlafond) {
  const detail = [r.source, r.numerateur != null && r.denominateur != null ? `${r.numerateur} / ${r.denominateur}` : null, r.erreur].filter(Boolean).join(' · ')
  // Lignes consécutives qui partagent le même sous-libellé : une seule cellule.
  const debut = r.sous_libelle && section.rows[i - 1]?.sous_libelle !== r.sous_libelle
  let taille = 0
  if (debut) while (section.rows[i + taille]?.sous_libelle === r.sous_libelle) taille++
  const classe = `prime-xls-label ${r.reutilise_conducteur ? 'zone-reused' : ''}`
  return h('tr', null,
    i === 0 && td('prime-xls-category', section.title, { rowspan: section.rows.length + 1 }),
    debut && td('zone-sublabel', r.sous_libelle, { rowspan: taille, colspan: 2 }),
    td(classe, r.label, { title: detail, colspan: r.sous_libelle ? null : 3 }),
    // Résultat absent (source manquante, dénominateur nul) : N/A plutôt qu'un 0 trompeur.
    td(`prime-xls-result ${r.resultat == null ? 'zone-na' : ''}`, r.resultat == null ? 'N/A' : val(r.resultat, r.unite), { title: r.erreur || null }),
    td('prime-xls-kpi', val(r.kpi_min, r.unite)), td('prime-xls-kpi', val(r.kpi_max, r.unite)),
    td('prime-xls-weight zone-weight', pct(r.ponderation)), td('prime-xls-bonus', pct(r.bonus)), td('prime-xls-amount', num(r.montant)),
    lignesPlafond > 0 && td('prime-xls-plafond-body', '', { rowspan: lignesPlafond }))
}

function tableauZone(d) {
  const secteurs = d.meta.departements?.length ? d.meta.departements.map(deptCode).join(' / ') : 'Tous'
  const total = d.sections.reduce((n, s) => n + s.rows.length + 1, 0)
  return h('div', { class: 'cond-dashboard prime-dashboard prime-excel-shell', cle: 'tableau' }, h('div', { class: 'prime-table-scroll' },
    h('table', { class: 'prime-excel-table zone-table', 'aria-label': `Prime Responsable de zone ${secteurs}` },
      colonnes([...'abcdefghijk'].map((c) => `zone-c-${c}`)),
      h('thead', null,
        h('tr', { class: 'prime-xls-toprow' }, th('prime-xls-sector', `Secteurs : ${secteurs}`, { colspan: 4 }),
          th('prime-xls-super', 'Prime (Secteur)', { colspan: 6 }), th('prime-xls-head prime-xls-plafond-title', 'Plafond Prime')),
        h('tr', { class: 'prime-xls-headrow' }, th('prime-xls-head', 'Indicateurs', { colspan: 4 }),
          ['Résultat', 'KPI Point\nMIN', 'KPI Point\nMAX', 'Pondération', 'Bonus\nAtteint (%)', 'Montant'].map((t) => th('prime-xls-head prime-xls-wrap', lignes(t))),
          th('prime-xls-cap', d.plafond))),
      h('tbody', null,
        d.sections.map((s, si) => [
          s.rows.map((r, i) => ligne(r, i, s, si === 0 && i === 0 ? total : 0)),
          h('tr', { class: 'chef-sum' }, td('', s.somme_label, { colspan: 6 }), td('', pct(s.ponderation)), h('td'), td('', num(s.montant)))]),
        h('tr', { class: 'chef-total' }, td('', 'TOTAL', { colspan: 7 }), td('', pct(d.total.ponderation)), h('td'), td('', num(d.total.montant)), td('', num(d.total.prime)))))))
}

function diagnostics(d) {
  const erreurs = d.sections.flatMap((s) => s.rows.filter((r) => r.erreur).map((r) => ({ titre: `${s.title} · ${r.label}`, texte: r.erreur })))
  if (d.meta.conducteur_erreur) erreurs.unshift({ titre: 'Prime Conducteur', texte: d.meta.conducteur_erreur })
  return messages((d.warnings || []).map((texte) => ({ texte })), erreurs, `${erreurs.length} indicateur(s) sans données — affichés « N/A », sans montant`, 4)
}

export function pageZone() {
  const p = creerPrime('/api/reports/zone', 'responsable_zone.xlsx')
  const baremes = panneauBaremes('zone', p.actualiser)
  const choix = selection({ parCharge: true })
  p.actualiser()
  const vue = () => {
    const d = p.donnees
    return h('div', { cle: 'zone', 'aria-busy': p.chargement ? 'true' : 'false' },
      entete('Indicateurs RACC, SAV et pénalités de la sélection.', 'Survolez un indicateur pour voir sa source et son calcul (numérateur / dénominateur). Les valeurs reprises de la Prime Conducteur y sont signalées.',
        p.pret() && [h('span', { class: 'cond-count-num' }, num(d.total.prime)), h('span', { class: 'cond-count-lbl' }, ` / ${d.plafond} € de plafond`)]),
      actions(p, 'L’export ajoute un onglet « Contrôle des calculs » (numérateur, dénominateur, source).'),
      choixMois(p), d && baremes(d.meta.period),
      d && choix({ meta: d.meta, appliquee: p.selection, appliquer: p.appliquer, desactive: p.occupe() }),
      attente(p, 'Calcul de la Prime Responsable de zone…', 'Reprise des indicateurs Conducteur et lecture des fichiers de zone.'),
      erreurPrime(p),
      p.pret() && [etatSources(d.sources, d.meta.period), diagnostics(d), tableauZone(d)])
  }
  vue.quitter = p.arreter
  return vue
}
