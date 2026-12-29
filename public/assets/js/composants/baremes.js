// Barèmes (KPI MIN / MAX, bonus, pondération, plafond) et figement du mois.
// Modifier et figer : selon les droits accordés à chaque compte.
import { creerEtat, h } from '../dom.js'
import { envoyer, json } from '../api.js'
import { nombreFr } from '../formats.js'

const CHAMPS = [['min', 'KPI MIN'], ['max', 'KPI MAX'], ['bonus_max', 'Bonus si KPI max'], ['ponderation', 'Pondération (%)'], ['valeur', 'Valeur']]

export function panneauBaremes(page, apresChangement) {
  const etat = creerEtat({ info: null, ouvert: false, brouillon: {}, erreur: null, occupe: false })
  let periode = null

  const charger = async () => {
    const demandee = periode
    try {
      const info = await json(`/api/parametres/${page}?period=${demandee}`)
      if (demandee === periode) etat.changer({ info })
    } catch (e) { if (demandee === periode) etat.changer({ erreur: e.message }) }
  }
  const saisie = (item, champ) => etat.brouillon[item.cle]?.[champ] ?? item.courant[champ]
  const modifier = (cle, champ, v) => etat.changer({ brouillon: { ...etat.brouillon, [cle]: { ...etat.brouillon[cle], [champ]: v } } })

  const executer = async (action) => {
    etat.changer({ occupe: true, erreur: null })
    try { await action(); apresChangement() }
    catch (e) { etat.changer({ erreur: e.message }) }
    finally { etat.changer({ occupe: false }) }
  }
  const enregistrer = () => {
    const changements = {}
    for (const [cle, champs] of Object.entries(etat.brouillon)) {
      changements[cle] = {}
      for (const [champ, v] of Object.entries(champs)) {
        const n = Number(String(v).replace(',', '.'))
        if (String(v).trim() === '' || Number.isNaN(n)) { etat.changer({ erreur: 'Chaque valeur modifiée doit être un nombre.' }); return }
        changements[cle][champ] = n
      }
    }
    executer(async () => {
      await json(`/api/parametres/${page}`, envoyer('PUT', { changements }))
      etat.changer({ brouillon: {} })
      await charger()
    })
  }
  const figer = (defiger) => {
    const motif = window.prompt(defiger
      ? `Motif du défigement de ${periode} (obligatoire) :`
      : `Figer ${periode} ? Les résultats, barèmes et sources de ce mois seront gelés. Motif (facultatif) :`, '')
    if (motif === null) return
    executer(async () => {
      await json(`/api/parametres/${page}/figements/${periode}`, envoyer(defiger ? 'DELETE' : 'POST', { motif }))
      await charger()
    })
  }

  const cellule = (item, champ, modifiable) => h('td', null,
    item.courant[champ] === undefined ? ''
      : modifiable ? h('input', { type: 'number', step: 'any', min: 0, value: saisie(item, champ), 'aria-label': `${item.label} — ${champ}`,
        oninput: (e) => modifier(item.cle, champ, e.target.value) })
        : nombreFr(item.courant[champ]),
    item.fige && item.courant[champ] !== undefined && item.fige[champ] !== item.courant[champ]
      && h('small', { class: 'bar-fige-val', title: 'Valeur gelée pour le mois figé' }, `(${nombreFr(item.fige[champ])})`))

  function corps(info) {
    const groupes = [...new Set(info.catalogue.map((i) => i.groupe))]
    const total = info.catalogue.reduce((t, i) => t + (i.courant.ponderation == null ? 0 : Number(saisie(i, 'ponderation')) || 0), 0)
    const juste = Math.abs(total - 100) <= 0.001
    const modifie = Object.keys(etat.brouillon).length > 0
    return h('div', { class: 'bar-body' },
      info.mois_fige && h('p', { class: 'field-hint field-hint-block' }, 'Ce mois est figé : il conserve les barèmes du figement. Les modifications ci-dessous s’appliquent aux mois non figés.'),
      !info.peut_modifier && h('p', { class: 'field-hint field-hint-block' }, 'Consultation seule : la modification des barèmes de cette page est accordée compte par compte (Panneau admin).'),
      h('div', { class: 'bar-scroll' }, h('table', { class: 'bar-table' },
        h('thead', null, h('tr', null, h('th', null, 'Indicateur'), CHAMPS.map(([, l]) => h('th', null, l)))),
        h('tbody', null, groupes.map((g) => [
          h('tr', { class: 'bar-group' }, h('td', { colspan: CHAMPS.length + 1 }, g)),
          info.catalogue.filter((i) => i.groupe === g).map((item) => h('tr', { cle: item.cle, class: etat.brouillon[item.cle] ? 'bar-dirty' : '' },
            h('td', { title: item.cle }, item.label), CHAMPS.map(([champ]) => cellule(item, champ, info.peut_modifier)))),
        ])))),
      h('div', { class: 'prime-selection-actions' },
        h('span', { class: `bar-total ${juste ? '' : 'bar-total-ko'}` }, `Total des pondérations : ${nombreFr(total)} % ${juste ? '✓' : '(doit faire 100 %)'}`),
        info.peut_modifier && [
          h('button', { type: 'button', class: 'btn-primary', disabled: etat.occupe || !modifie, onclick: enregistrer }, 'Enregistrer'),
          h('button', { type: 'button', class: 'btn-secondary', disabled: etat.occupe || !modifie,
            onclick: () => etat.changer({ brouillon: {}, erreur: null }) }, 'Annuler')]),
      info.historique?.length > 0 && h('details', { class: 'bar-history' }, h('summary', null, 'Historique des modifications'),
        h('ul', null, info.historique.map((x) => h('li', null, `${x.le.replace('T', ' ')} — `, h('strong', null, x.label), ` par ${x.par || '?'} : `,
          Object.keys(x.apres || {}).filter((k) => x.avant?.[k] !== x.apres[k])
            .map((k) => `${k} ${nombreFr(x.avant?.[k])} → ${nombreFr(x.apres[k])}`).join(', '))))))
  }

  return (nouvellePeriode) => {
    if (nouvellePeriode !== periode) { periode = nouvellePeriode; if (periode) charger() }
    const { info } = etat
    if (!info || !periode) return null
    const fige = info.mois_fige
    const auteur = fige && (fige.fige_par ? ` par ${fige.fige_par}` : fige.motif?.startsWith('Gel automatique') ? ' automatiquement (gel du 10)' : '')
    return h('section', { class: 'bar-panel', cle: 'baremes' },
      h('div', { class: 'bar-head' },
        h('span', { class: `bar-status ${fige ? 'bar-fige' : ''}` }, fige ? `🔒 ${periode} figé le ${fige.fige_le.replace('T', ' à ')}${auteur}`
          : `${periode} non figé : résultats recalculés à chaque consultation`),
        h('span', { class: 'bar-actions' },
          info.peut_figer && h('button', { type: 'button', class: fige ? 'btn-secondary' : 'btn-primary', disabled: etat.occupe,
            onclick: () => figer(!!fige) }, fige ? 'Défiger le mois' : 'Figer ce mois'),
          h('button', { type: 'button', class: 'btn-secondary', onclick: () => etat.changer({ ouvert: !etat.ouvert }) },
            etat.ouvert ? 'Fermer les barèmes' : info.peut_modifier ? 'Modifier les barèmes' : 'Voir les barèmes'))),
      etat.erreur && h('div', { class: 'upload-error', role: 'alert' }, etat.erreur),
      etat.ouvert && corps(info))
  }
}
