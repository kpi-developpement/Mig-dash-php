// Prime Conducteur : tableau au format de l'Excel, calcul des bonus et montants.
import { h } from '../dom.js'
import { deptCode } from '../departements.js'
import { nombre, pct } from '../formats.js'
import { panneauBaremes } from '../composants/baremes.js'
import { selection } from '../composants/selection.js'
import { actions, attente, choixMois, colonnes, creerPrime, entete, erreurPrime, lignes, td, th } from '../composants/prime-commun.js'

// ---------------------------------------------------------------- Calcul

/** Part du bonus atteinte, de 0 à 1. Si MIN > MAX, une valeur basse est meilleure. */
export function atteinte(v, min, max) {
  if (v === null || v === undefined || Number.isNaN(Number(v))) return null
  const inverse = min > max
  if (inverse ? v > min : v < min) return 0
  if (v === min) return 0.10
  if (inverse ? v <= max : v >= max) return 1
  return (v - min) / (max - min)
}

const somme = (liste, lire) => liste.reduce((t, x) => t + (Number(lire(x)) || 0), 0)

/** Toutes les lignes du tableau, avec les barèmes appliqués par le serveur. */
export function calculerPrime(donnees) {
  const s = donnees.sections || {}
  const parametres = donnees.meta?.parametres || {}
  const P = (cle, champ, defaut) => parametres[cle]?.[champ] ?? defaut
  const plafond = P('plafond', 'valeur', 600)
  const rang1 = s.indicateur_racc_par_rang?.performance_rdv_rang1 || {}

  // [barème, groupe, MIN, MAX] : valeurs d'origine si le serveur n'en donne pas.
  const rang = [['PLP', 'A', 97, 99], ['PLP', 'B', 97, 99], ['PLP', 'C', 97, 99],
    ['Hotline', 'A', 93, 95], ['Hotline', 'B', 88, 95], ['Hotline', 'C', 93, 95],
    ['Construction', 'A', 88, 90], ['Construction', 'B', 87, 90], ['Construction', 'C', 87, 90]].map(([bareme, groupe, dMin, dMax]) => {
    const { repartition: rep, resultat: res } = rang1[bareme]?.[groupe] || {}
    const min = P(`r1.${bareme}.${groupe}`, 'min', dMin)
    const max = P(`r1.${bareme}.${groupe}`, 'max', dMax)
    return { bareme, groupe, rep, res, min, max, bonus: res == null || rep == null ? null : atteinte(res, min, max) * rep }
  })
  const blocRang = { bonus: P('r1.bloc', 'bonus_max', 10), poids: P('r1.bloc', 'ponderation', 12.5) }
  const montantRang = rang.some((r) => r.res != null) ? plafond * (blocRang.poids / 100) * somme(rang, (r) => r.bonus / 100) : null

  const securisation = [['Migration', 'migration', s.indicateur_racc_global?.migration, 70, 80],
    ['P1', 'p1', s.indicateur_delai_1er_rdv?.p1, 70, 80], ['P2', 'p2', s.indicateur_delai_1er_rdv?.p2, 85, 90],
    ['Rang 4 et + ', 'rang4', s.indicateur_racc_par_rang?.rang4_plus, 75, 85]].map(([libelle, cle, source, dMin, dMax]) => {
    const min = P(`secu.${cle}`, 'min', dMin)
    const max = P(`secu.${cle}`, 'max', dMax)
    return { libelle, res: source?.taux, min, max, bonus: atteinte(source?.taux, min, max) }
  })
  const blocSecu = { bonus: P('secu.bloc', 'bonus_max', 10), poids: P('secu.bloc', 'ponderation', 10) }
  const montantSecu = securisation.some((r) => r.res != null) ? plafond * (blocSecu.poids / 100) * somme(securisation, (r) => r.bonus) : null

  /** [clé, libellé, résultat, MIN, MAX, bonus max, pondération, options] */
  const lignesSimples = (definitions) => definitions.map(([cle, libelle, res, dMin, dMax, dBonus, dPoids, options]) => {
    const min = P(cle, 'min', dMin)
    const max = P(cle, 'max', dMax)
    const poids = P(cle, 'ponderation', dPoids)
    const bonus = atteinte(res, min, max)
    return { libelle, res, min, max, bonusMax: P(cle, 'bonus_max', dBonus), poids, bonus,
      montant: bonus == null ? null : plafond * (poids / 100) * bonus, ...options }
  })
  const absence = s.absence_technicien
  const sav = s.indicateur_sav || {}
  const samedi = s.samedi_travaille || {}
  const penalite = (cle) => s.penalites?.[cle]?.montant ?? null

  const racc = lignesSimples([
    ['gem', 'Taux transformation GEM ', s.indicateur_gem_nok?.taux_transformation_gem?.taux, 80, 90, 5, 5],
    ['satcli_ok', 'Satcli ( sur RDV OK)', s.indicateur_satcli_ok?.satcli_ok?.taux, 87, 95, 5, 5],
    ['satcli_nok', 'Satcli ( sur RDV NOK)', s.indicateur_satcli_nok?.satcli_nok?.taux, 30, 45, 5, 5],
    ['absence', "Taux d'absence technicien ", absence?.taux ?? null, 1, 0, 5, 7.5,
      { accent: true, affichage: absence && `${absence.affichage} (${pct(absence.taux)})` }],
    ['samedi_racc', 'Performance global Racc ( hors brassage )  Samedi travaillé', samedi.racc?.taux ?? null, 85, 95, 5, 5,
      { accent: true, samedis: samedi.racc?.samedis || [] }],
  ])
  const lignesSav = lignesSimples([
    ['cr_ok', 'Taux de CR OK', sav.q25_2?.taux, 83, 90, 10, 10],
    ['secu_rdv', 'Sécurisation de RDV', sav.q25_4?.taux, 1, 0, 5, 5],
    ['clients', 'CLIENTS TRES INSATISFAIT', sav.q25_3?.taux, 10, 4, 5, 5],
    ['delai_reception', 'Délais reception CR en jour ', sav.delai_reception?.p95_jours, 2, 0, 5, 2.5, { unite: 'jours', accent: true }],
    ['audit', 'Délai de traitement Audit PM', s.indicateur_report_rdv?.delai_audit_pm?.p90_jours, 3, 1, 5, 2.5, { unite: 'jours' }],
    ['ree', 'DELAI traitement remis en etat', s.indicateur_delai_ree?.delai_ree?.p90_jours, 9, 3, 5, 2.5, { unite: 'jours' }],
    ['samedi_sav', 'Performance global SAV  Samedi travaillé', samedi.sav?.taux ?? null, 87, 90, 5, 2.5,
      { accent: true, samedis: samedi.sav?.samedis || [] }],
  ])
  const penalites = lignesSimples([
    ['malfacons', 'MALFACONS\nMontant des pénalités sur la Malfaçons', penalite('malfacons'), 500, 0, 5, 5, { unite: 'montant' }],
    ['audits', "AUDITS\nMontant des pénalités sur l'Audits", penalite('audits'), 200, 0, 2.5, 2.5, { unite: 'montant' }],
    ['check', 'Check-voisinage\nMontant des pénalités sur Check-voisinage', penalite('check_voisinage'), 200, 0, 2.5, 5, { unite: 'montant' }],
    ['coupure', 'Taux de coupure', penalite('taux_coupure'), 100, 0, 2.5, 2.5, { unite: 'montant' }],
    ['fraude', 'Fraude PTO', s.fraude_pto?.taux ?? null, 5, 1, 2.5, 5],
  ])

  /** Total d'une famille ; montant vide si aucun de ses indicateurs n'a de données. */
  const total = (liste, blocs = []) => ({
    bonus: somme(liste, (r) => r.bonusMax) + somme(blocs, (b) => b.bonus),
    poids: somme(liste, (r) => r.poids) + somme(blocs, (b) => b.poids),
    montant: liste.some((r) => r.montant != null) || blocs.some((b) => b.montant != null)
      ? somme(liste, (r) => r.montant) + somme(blocs, (b) => b.montant) : null,
  })
  const totaux = {
    racc: total(racc, [{ ...blocRang, montant: montantRang }, { ...blocSecu, montant: montantSecu }]),
    sav: total(lignesSav), penalites: total(penalites),
  }
  const connus = Object.values(totaux).filter((t) => t.montant != null)
  return { plafond, rang, blocRang, montantRang, securisation, blocSecu, montantSecu, racc, sav: lignesSav, penalites, totaux,
    total: connus.length ? somme(connus, (t) => t.montant) : null }
}

// ---------------------------------------------------------------- Tableau

const resultat = (r) => r.affichage ?? (r.unite ? nombre(r.res) : pct(r.res))
const seuil = (v, unite) => (unite ? nombre(v, 0) : pct(v))
const caseVide = () => h('td', { class: 'prime-xls-repartition prime-xls-repartition-merged' })

function noteSamedis(samedis) {
  return samedis && h('span', { class: 'prime-xls-samedis' }, samedis.length
    ? `Samedis : ${samedis.map((d) => `${d.slice(8, 10)}/${d.slice(5, 7)}`).join(', ')}` : 'Aucun samedi sélectionné')
}

const ligneSimple = (categorie) => (r, i, liste) => h('tr', null,
  categorie && i === 0 && td('prime-xls-category', categorie, { rowspan: liste.length + 1 }),
  td(`prime-xls-label ${r.accent ? 'prime-xls-highlight' : ''}`, [lignes(r.libelle), noteSamedis(r.samedis)], { colspan: 3 }), caseVide(),
  td('prime-xls-result', resultat(r)), td('prime-xls-kpi', seuil(r.min, r.unite)), td('prime-xls-kpi', seuil(r.max, r.unite)),
  td('prime-xls-kpi', pct(r.bonusMax)), td('prime-xls-weight', pct(r.poids)),
  td('prime-xls-bonus', r.bonus == null ? '' : pct(r.bonus * 100)), td('prime-xls-amount', nombre(r.montant)))

const ligneSomme = (libelle, t) => h('tr', { class: 'prime-xls-sumrow' }, td('prime-xls-sumlabel', libelle, { colspan: 7 }),
  td('', pct(t.bonus)), td('', pct(t.poids)), h('td'), td('', nombre(t.montant)))

function tableauPrime(donnees) {
  const c = calculerPrime(donnees)
  const { meta } = donnees
  const secteurs = meta.departements?.length ? meta.departements.map(deptCode).join(', ') : 'Tous'
  const fusion = (n) => ({ rowspan: n })
  return h('div', { class: 'cond-dashboard prime-dashboard prime-excel-shell', cle: 'tableau' }, h('div', { class: 'prime-table-scroll' },
    h('table', { class: 'prime-excel-table', 'aria-label': `Prime secteur ${secteurs}` },
      colonnes([...'abcdefghijklm'].map((x) => `c-${x}`)),
      h('thead', null,
        h('tr', { class: 'prime-xls-toprow' }, th('prime-xls-sector', `Secteurs :${secteurs}`, { colspan: 4 }),
          th('prime-xls-head prime-xls-wrap', lignes('Répartitions\ndes RDV'), fusion(2)),
          th('prime-xls-super', 'Prime (Secteur)', { colspan: 7 }), th('prime-xls-head prime-xls-plafond-title', 'Plafond Prime')),
        h('tr', { class: 'prime-xls-headrow' }, th('prime-xls-head', 'Indicateurs', { colspan: 4 }),
          ['Résultat', 'KPI Point\nMIN', 'KPI Point\nMAX', 'Bonus si\nKPI max\natteint', 'Pondération', 'Bonus\nAtteint (%)', 'Montant']
            .map((t) => th('prime-xls-head prime-xls-wrap', lignes(t))),
          th('prime-xls-cap', c.plafond))),
      h('tbody', null,
        c.rang.map((r, i) => h('tr', null,
          i === 0 && td('prime-xls-category', 'RACC', fusion(9 + 4 + c.racc.length + 1)),
          i === 0 && td('prime-xls-mainlabel', lignes('Performances\ndes RDV\nd’installation\nde Rang 1 (par\ndate de RDV)'), fusion(9)),
          i % 3 === 0 && td('prime-xls-bareme', `Barème ${r.bareme}`, fusion(3)),
          td('prime-xls-group', `GROUPE ${r.groupe}`), td('prime-xls-repartition', pct(r.rep)), td('prime-xls-result', pct(r.res)),
          td('prime-xls-kpi', pct(r.min)), td('prime-xls-kpi', pct(r.max)),
          i === 0 && td('prime-xls-kpi prime-xls-merged', pct(c.blocRang.bonus), fusion(9)),
          i === 0 && td('prime-xls-weight prime-xls-merged', pct(c.blocRang.poids), fusion(9)),
          td('prime-xls-bonus', pct(r.bonus)),
          i === 0 && td('prime-xls-amount prime-xls-merged', nombre(c.montantRang), fusion(9)),
          i === 0 && td('prime-xls-plafond-body', '', fusion(9 + 4 + c.racc.length + 1 + c.sav.length + 1 + c.penalites.length + 1)))),
        c.securisation.map((r, i) => h('tr', null,
          i === 0 && td('prime-xls-security', 'Sécurisation', { rowspan: 4, colspan: 2 }),
          td('prime-xls-group', r.libelle), caseVide(), td('prime-xls-result', pct(r.res)),
          td('prime-xls-kpi', pct(r.min)), td('prime-xls-kpi', pct(r.max)),
          i === 0 && td('prime-xls-kpi prime-xls-merged', pct(c.blocSecu.bonus), fusion(4)),
          i === 0 && td('prime-xls-weight prime-xls-merged', pct(c.blocSecu.poids), fusion(4)),
          td('prime-xls-bonus', r.bonus == null ? '' : pct(r.bonus * 100)),
          i === 0 && td('prime-xls-amount prime-xls-merged', nombre(c.montantSecu), fusion(4)))),
        c.racc.map(ligneSimple(null)), ligneSomme('Somme RACC', c.totaux.racc),
        c.sav.map(ligneSimple('SAV')), ligneSomme('Somme SAV', c.totaux.sav),
        c.penalites.map(ligneSimple('Pénalités')), ligneSomme('Somme Pénalités', c.totaux.penalites),
        h('tr', { class: 'prime-xls-totalrow' }, td('', 'TOTAL Général', { colspan: 8 }),
          td('', pct(c.totaux.racc.bonus + c.totaux.sav.bonus + c.totaux.penalites.bonus)),
          td('', pct(c.totaux.racc.poids + c.totaux.sav.poids + c.totaux.penalites.poids)), h('td'), td('', nombre(c.total)), td('', nombre(c.total)))))))
}

// ---------------------------------------------------------------- Aide sur les sources manquantes

function diagnostics({ meta }) {
  const erreurs = meta.errors || {}
  const manquants = meta.files_missing || []
  const conseil = (titre, paragraphes, erreur) => h('div', { class: 'prime-guidance-item' }, h('strong', null, titre),
    paragraphes.map((p) => h('p', null, p)),
    erreur && h('details', null, h('summary', null, 'Détail technique'), h('code', null, erreur)))
  const conseils = []
  if (manquants.includes('prime_gem_nok') || erreurs.prime_gem_nok) conseils.push(conseil('Transformation GEM — nouveau fichier Prime nécessaire', [
    erreurs.prime_gem_nok ? 'Le fichier Prime — GEM NOK est présent, mais ses volumes ne peuvent pas être exploités pour ce mois.'
      : (meta.sources_in_period || []).includes('gem_nok_tcd')
        ? 'GEM NOK TCD est déjà importé, mais il contient « TX GEM NOK » et non les volumes « TERMINEE_OK » et « TERMINEE_NOK » attendus par le calcul.'
        : 'La source Prime — GEM NOK n’est pas disponible pour le mois sélectionné.',
    'Formule : taux GEM = TERMINEE_OK / (TERMINEE_OK + TERMINEE_NOK) × 100, après addition des volumes du département et du mois sélectionnés.',
    'À faire : dans Données Zouheir, importer le CSV « transfo gem 1.csv » comme Prime — GEM NOK, avec le mois concerné.'], erreurs.prime_gem_nok))
  if (manquants.includes('prime_p1_p2') || erreurs.delais_1er_rdv_tcd) conseils.push(conseil('P1 / P2 — source Prime à vérifier', [
    'Pour le mois sélectionné, importer « Performance P1.xlsx » dans Données Zouheir (source « Prime — Taux P1/P2 »). L’ancien « TCD Délais du 1er RDV » est conservé séparément, car ses colonnes peuvent être différentes.'], erreurs.delais_1er_rdv_tcd))
  if (manquants.includes('delais_audit_ftth') || erreurs.delais_audit_ftth) conseils.push(conseil('Audit PM et REE — fichier « Audit et remise en état » manquant ou non exploitable', [
    'Délai de traitement Audit PM = P90 de « Percentile délai traitement mainteneur » sur les catégories Audit + PM ZMD AMII. Délai traitement remis en état = P90 de la même colonne sur la seule catégorie Remise en état.',
    'À faire : importer ou corriger « Graphe Délais Audit FTTH » dans Données Zouheir pour le mois sélectionné.'], erreurs.delais_audit_ftth))
  const autres = Object.entries(erreurs).filter(([k]) => !['gem_nok_tcd', 'delais_1er_rdv_tcd', 'new_tcd_report', 'delais_audit_ftth', 'prime_gem_nok'].includes(k))
  if (!conseils.length && !autres.length) return null
  return h('section', { class: 'prime-guidance', 'aria-label': 'Indicateurs en attente de données exploitables', cle: 'messages' },
    h('div', { class: 'prime-guidance-heading' }, h('span', { class: 'prime-guidance-icon', 'aria-hidden': 'true' }, '!'),
      h('div', null, h('h3', null, 'Certains indicateurs restent à compléter'),
        h('p', null, 'Les fichiers historiques sont conservés. Un import réussi ne garantit pas que son format correspond à toutes les formules de la Prime.'))),
    h('div', { class: 'prime-guidance-list' }, conseils,
      autres.length > 0 && h('details', { class: 'prime-guidance-other' }, h('summary', null, `${autres.length} autre(s) source(s) à vérifier — détails techniques`),
        h('ul', null, autres.map(([source, message]) => h('li', null, h('strong', null, source), ` : ${message}`))))))
}

export function pagePrime() {
  const p = creerPrime('/api/reports/prime', 'prime.xlsx')
  const baremes = panneauBaremes('prime', p.actualiser)
  const choix = selection({ samedis: true })
  p.actualiser()
  const vue = () => {
    const d = p.donnees
    const presentes = d?.meta.sources_in_period || []
    return h('div', { cle: 'prime', 'aria-busy': p.chargement ? 'true' : 'false' },
      entete('Calculée à partir des fichiers de Données Zouheir.', 'Aucun import n’est réalisé ici : la prime utilise les 11 fichiers mensuels importés dans Données Zouheir, ainsi que les fichiers Pénalités, Fraude PTO et Absence technicien s’ils sont disponibles.',
        d ? [h('span', { class: 'cond-count-num' }, (d.meta.files_in_db || []).length),
          h('span', { class: 'cond-count-lbl' }, ` / ${d.meta.expected_sources || 11} sources en base`)]
          : h('span', { class: 'cond-count-lbl' }, p.chargement ? 'Chargement des sources…' : 'Sources indisponibles')),
      actions(p, 'L’export reprend la maquette Excel fournie (mise en page, seuils, pondérations et formules).'),
      choixMois(p, d && `${presentes.length} / ${d.meta.expected_sources} sources présentes pour ce mois. Les autres mois ne sont pas mélangés au calcul.`),
      d && baremes(d.meta.period),
      d && choix({ meta: d.meta, sections: d.sections, appliquee: p.selection, appliquer: p.appliquer, desactive: p.occupe() }),
      attente(p, 'Chargement de la Prime en cours…', 'Lecture des sources de Données Zouheir et calcul des indicateurs. La durée dépend du volume des fichiers.'),
      erreurPrime(p),
      p.pret() && [diagnostics(d), presentes.length ? tableauPrime(d)
        : h('div', { class: 'empty-panel' }, h('div', { class: 'empty-panel-inner' }, h('div', { class: 'empty-panel-icon' }, '📊'),
          h('h3', null, 'Aucune donnée pour ce mois de Prime'), h('p', null, 'Importez les fichiers correspondant au mois sélectionné dans « Données Zouheir ».')))])
  }
  vue.quitter = p.arreter
  return vue
}
